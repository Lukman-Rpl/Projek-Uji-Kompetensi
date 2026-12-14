<?php
namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Categories;
use App\Models\Transaction;
use App\Models\Wallet;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TransactionController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Menampilkan seluruh transaksi yang relevan bagi user
     * (Transaksi Personal User + Transaksi Anggota Lain di Group yang User Ikuti)
     */
    public function index(Request $request)
    {
        $user = Auth::user();

        // Ambil semua ID grup yang diikuti oleh user
        $userGroupIds = $user->groups()->pluck('groups.id');

        // Kueri Transaksi: Personal milik user ATAU Transaksi yang terjadi di Group-nya
        $query = Transaction::with(['user', 'wallet', 'group', 'category', 'categories'])
            ->where(function ($q) use ($user, $userGroupIds) {
                $q->where('user_id', $user->id)
                  ->orWhereIn('group_id', $userGroupIds);
            });

        // Filter Opsional: Berdasarkan Tanggal Mulai
        if ($request->filled('start_date')) {
            $query->whereDate('date', '>=', $request->start_date);
        }

        // Filter Opsional: Berdasarkan Tanggal Selesai
        if ($request->filled('end_date')) {
            $query->whereDate('date', '<=', $request->end_date);
        }

        // Filter Opsional: Berdasarkan Dompet
        if ($request->filled('wallet_id')) {
            $query->where('wallet_id', $request->wallet_id);
        }

        // Transfers are stored as paired income/expense records, not cash flow.
        if ($request->type === 'transfer') {
            $query->where('is_transfer', true);
        } elseif ($request->filled('type') && in_array($request->type, ['income', 'expense'])) {
            $query->where('type', $request->type)->where('is_transfer', false);
        }

        // Filter Opsional: Pencarian berdasarkan deskripsi
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('description', 'like', "%{$search}%");
            });
        }

        $transactions = $query->latest('date')->latest('created_at')->paginate(15)->withQueryString();

        // Ambil list wallet milik user untuk dropdown pada filter view
        $wallets = Wallet::where('user_id', $user->id)
            ->orWhereIn('group_id', $userGroupIds)
            ->get();
        $categories = Categories::where('categories', '!=', 'Transfer')->orderBy('categories')->get();

        return view('transactions.index', compact('transactions', 'wallets', 'categories'));
    }

    /**
     * Menampilkan detail satu transaksi tertentu
     */
    public function show($id)
    {
        $user = Auth::user();
        $userGroupIds = $user->groups()->pluck('groups.id');

        $transaction = Transaction::with(['user', 'wallet', 'relatedWallet', 'group', 'category', 'categories'])
            ->where(function ($q) use ($user, $userGroupIds) {
                $q->where('user_id', $user->id)
                  ->orWhereIn('group_id', $userGroupIds);
            })
            ->findOrFail($id);

        if ($transaction->related_wallet_id && !$this->accessibleWalletsQuery()
            ->whereKey($transaction->related_wallet_id)
            ->exists()) {
            $transaction->setRelation('relatedWallet', null);
        }

        return view('transactions.show', compact('transaction'));
    }

    /**
     * Menyimpan transaksi baru dari Web (jika ada form input transaksi di web)
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'type' => 'required|in:income,expense,transfer',
            'wallet_id' => 'required_if:type,income,expense|nullable|exists:wallets,id',
            'from_wallet_id' => 'required_if:type,transfer|nullable|exists:wallets,id',
            'to_wallet_id' => 'required_if:type,transfer|nullable|exists:wallets,id',
            'category_id' => 'required_if:type,income,expense|nullable|exists:categories,id',
            'amount' => 'required|numeric|min:0.01',
            'date' => 'required|date',
            'description' => 'nullable|string|max:255',
        ]);

        if ($validated['type'] === 'transfer') {
            return $this->storeTransfer($validated);
        }

        return DB::transaction(function () use ($validated, $request) {
            $wallet = $this->accessibleWalletsQuery()
                ->whereKey($validated['wallet_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($validated['type'] === 'expense' && $wallet->balance < $validated['amount']) {
                throw ValidationException::withMessages([
                    'amount' => ['Saldo tercatat pada akun ini tidak mencukupi.'],
                ]);
            }

            if ($validated['type'] === 'expense') {
                $category = Categories::findOrFail($validated['category_id']);
                if ($category->limit_amount > 0) {
                    $date = Carbon::parse($validated['date']);
                    $spent = Transaction::where('wallet_id', $wallet->id)
                        ->where('category_id', $category->id)
                        ->where('type', 'expense')
                        ->where('is_transfer', false)
                        ->whereBetween('date', [$date->copy()->startOfMonth(), $date->copy()->endOfMonth()])
                        ->sum('amount');

                    if ($spent + $validated['amount'] > $category->limit_amount) {
                        throw ValidationException::withMessages([
                            'amount' => ["Transaksi melebihi batas anggaran kategori {$category->categories}."],
                        ]);
                    }
                }
            }

            $wallet->balance += $validated['type'] === 'income'
                ? $validated['amount']
                : -$validated['amount'];
            $wallet->save();

            $transaction = Transaction::create([
                'user_id' => Auth::id(),
                'wallet_id' => $wallet->id,
                'group_id' => $wallet->group_id,
                'category_id' => $validated['category_id'],
                'amount' => $validated['amount'],
                'type' => $validated['type'],
                'date' => $validated['date'],
                'description' => $validated['description'] ?? null,
            ]);

            if ($request->wantsJson()) {
                return response()->json([
                    'status' => 'success',
                    'message' => 'Transaksi berhasil dicatat.',
                    'data' => $transaction,
                ], 201);
            }

            return redirect()->route('transactions.index')->with('success', 'Transaksi berhasil dicatat.');
        });
    }

    private function storeTransfer(array $validated)
    {
        if ((int) $validated['from_wallet_id'] === (int) $validated['to_wallet_id']) {
            throw ValidationException::withMessages([
                'to_wallet_id' => ['Pilih akun tujuan yang berbeda dari akun asal.'],
            ]);
        }

        return DB::transaction(function () use ($validated) {
            $wallets = $this->accessibleWalletsQuery()
                ->whereIn('id', [$validated['from_wallet_id'], $validated['to_wallet_id']])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $fromWallet = $wallets->get($validated['from_wallet_id']);
            $toWallet = $wallets->get($validated['to_wallet_id']);

            if (!$fromWallet || !$toWallet) {
                abort(403, 'Akun yang dipilih tidak dapat diakses.');
            }

            if ($fromWallet->group_id && !Auth::user()->groups()
                ->where('groups.id', $fromWallet->group_id)
                ->wherePivot('role', 'admin')
                ->exists()) {
                abort(403, 'Hanya admin keuangan bersama yang dapat mentransfer keluar.');
            }

            if ($fromWallet->balance < $validated['amount']) {
                throw ValidationException::withMessages([
                    'amount' => ['Saldo tercatat pada akun asal tidak mencukupi.'],
                ]);
            }

            $fromWallet->decrement('balance', $validated['amount']);
            $toWallet->increment('balance', $validated['amount']);

            $transferId = (string) Str::uuid();
            $transferCategory = Categories::firstOrCreate(['categories' => 'Transfer']);
            $description = $validated['description'] ?? null;

            $outTransaction = Transaction::create([
                'user_id' => Auth::id(),
                'wallet_id' => $fromWallet->id,
                'group_id' => $fromWallet->group_id,
                'category_id' => $transferCategory->id,
                'amount' => $validated['amount'],
                'type' => 'expense',
                'is_transfer' => true,
                'transfer_id' => $transferId,
                'related_wallet_id' => $toWallet->id,
                'date' => $validated['date'],
                'description' => "Transfer ke {$toWallet->name}".($description ? " - {$description}" : ''),
            ]);

            Transaction::create([
                'user_id' => Auth::id(),
                'wallet_id' => $toWallet->id,
                'group_id' => $toWallet->group_id,
                'category_id' => $transferCategory->id,
                'amount' => $validated['amount'],
                'type' => 'income',
                'is_transfer' => true,
                'transfer_id' => $transferId,
                'related_wallet_id' => $fromWallet->id,
                'date' => $validated['date'],
                'description' => "Transfer dari {$fromWallet->name}".($description ? " - {$description}" : ''),
            ]);

            return redirect()->route('transactions.index')->with('success', 'Transfer antar akun berhasil dicatat.');
        });
    }

    private function accessibleWalletsQuery()
    {
        $user = Auth::user();
        $groupIds = $user->groups()->pluck('groups.id');

        return Wallet::where(function ($query) use ($user, $groupIds) {
            $query->where('user_id', $user->id)
                ->orWhereIn('group_id', $groupIds);
        });
    }
}