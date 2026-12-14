package com.example.sakubijak

import android.app.DatePickerDialog
import android.app.TimePickerDialog
import android.os.Bundle
import android.widget.ArrayAdapter
import android.widget.Toast
import androidx.appcompat.app.AppCompatActivity
import androidx.lifecycle.lifecycleScope
import com.example.sakubijak.databinding.ActivityAddTransactionBinding
import kotlinx.coroutines.launch
import org.json.JSONObject
import java.text.SimpleDateFormat
import java.util.Calendar
import java.util.Locale

class AddTransactionActivity : AppCompatActivity() {

    private lateinit var binding: ActivityAddTransactionBinding
    private val calendar = Calendar.getInstance()

    private lateinit var apiService: ApiService
    private lateinit var prefManager: PreferenceManager

    data class CategoryItem(val id: Long, val name: String) {
        override fun toString(): String = name
    }

    data class WalletOption(val wallet: WalletResponse) {
        override fun toString(): String = wallet.getFormattedLabel()
    }

    private val categoryList = listOf(
        CategoryItem(1, "Makanan & Minuman"),
        CategoryItem(2, "Transportasi"),
        CategoryItem(3, "Belanja"),
        CategoryItem(4, "Tagihan & Utilitas"),
        CategoryItem(5, "Hiburan"),
        CategoryItem(6, "Pendidikan"),
        CategoryItem(7, "Lainnya")
    )
    private val walletList = mutableListOf<WalletResponse>()

    private var selectedCategoryId: Long? = null
    private var selectedWalletId: Long = -1L
    private var transactionType: String = "expense"

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        binding = ActivityAddTransactionBinding.inflate(layoutInflater)
        setContentView(binding.root)

        apiService = ApiClient.getApiService(this)
        prefManager = PreferenceManager(this)

        transactionType = intent.getStringExtra(EXTRA_TRANSACTION_TYPE)
            ?.takeIf { it == "income" || it == "expense" }
            ?: "expense"
        selectedWalletId = intent.getLongExtra(EXTRA_WALLET_ID, prefManager.getActiveWalletId())
        setupTransactionCopy()

        binding.btnBack.setOnClickListener { finish() }
        binding.btnClear.setOnClickListener { clearForm() }

        setupCategoryDropdown()
        fetchWallets()
        setupDatePicker()
        setupTimePicker()
        initDefaultDateTime()

        binding.btnSave.setOnClickListener {
            saveTransaction()
        }
    }

    private fun setupTransactionCopy() {
        val isIncome = transactionType == "income"
        val label = if (isIncome) "Pemasukan" else "Pengeluaran"
        binding.tvTransactionTitle.text = "Tambah $label"
        binding.tvTransactionTypeBanner.text = "Pencatatan $label"
        binding.tvTransactionTypeBanner.setTextColor(
            getColor(if (isIncome) R.color.success_green else R.color.danger_red)
        )
        binding.cardTransactionType.setCardBackgroundColor(
            getColor(if (isIncome) R.color.light_green_bg else R.color.light_red_bg)
        )
        binding.ivTransactionTypeIcon.setImageResource(
            if (isIncome) android.R.drawable.arrow_up_float else android.R.drawable.arrow_down_float
        )
        binding.ivTransactionTypeIcon.imageTintList = android.content.res.ColorStateList.valueOf(
            getColor(if (isIncome) R.color.success_green else R.color.danger_red)
        )
        binding.btnSave.text = "Simpan $label"
    }

    private fun setupCategoryDropdown() {
        val adapter = ArrayAdapter(this, android.R.layout.simple_dropdown_item_1line, categoryList)
        binding.dropdownCategory.setAdapter(adapter)

        binding.dropdownCategory.setOnItemClickListener { _, _, position, _ ->
            val selectedCategory = adapter.getItem(position)
            selectedCategoryId = selectedCategory?.id
        }
    }

    private fun fetchWallets() {
        lifecycleScope.launch {
            try {
                val response = apiService.getWallets()
                val wallets = response.body()?.data?.all
                if (!response.isSuccessful || wallets == null) {
                    Toast.makeText(
                        this@AddTransactionActivity,
                        "Gagal memuat daftar akun keuangan.",
                        Toast.LENGTH_LONG
                    ).show()
                    return@launch
                }

                walletList.clear()
                walletList.addAll(wallets)
                val options = walletList.map(::WalletOption)
                binding.dropdownWallet.setAdapter(
                    ArrayAdapter(this@AddTransactionActivity, android.R.layout.simple_dropdown_item_1line, options)
                )
                binding.dropdownWallet.setOnItemClickListener { _, _, position, _ ->
                    selectedWalletId = walletList[position].id
                }

                val selected = walletList.firstOrNull { it.id == selectedWalletId }
                    ?: walletList.firstOrNull { it.isActive }
                    ?: walletList.firstOrNull()
                if (selected != null) {
                    selectedWalletId = selected.id
                    binding.dropdownWallet.setText(selected.getFormattedLabel(), false)
                } else {
                    selectedWalletId = -1L
                    Toast.makeText(
                        this@AddTransactionActivity,
                        "Belum ada akun keuangan. Tambahkan akun sebelum mencatat transaksi.",
                        Toast.LENGTH_LONG
                    ).show()
                }
            } catch (e: Exception) {
                Toast.makeText(
                    this@AddTransactionActivity,
                    "Gagal memuat akun keuangan: ${e.localizedMessage ?: "periksa koneksi"}",
                    Toast.LENGTH_LONG
                ).show()
            }
        }
    }

    private fun setupDatePicker() {
        val sdfDate = SimpleDateFormat("yyyy-MM-dd", Locale.US)

        val dateSetListener = DatePickerDialog.OnDateSetListener { _, year, month, dayOfMonth ->
            calendar.set(Calendar.YEAR, year)
            calendar.set(Calendar.MONTH, month)
            calendar.set(Calendar.DAY_OF_MONTH, dayOfMonth)
            binding.etDate.setText(sdfDate.format(calendar.time))
        }

        binding.etDate.setOnClickListener {
            DatePickerDialog(
                this,
                dateSetListener,
                calendar.get(Calendar.YEAR),
                calendar.get(Calendar.MONTH),
                calendar.get(Calendar.DAY_OF_MONTH)
            ).show()
        }
    }

    private fun setupTimePicker() {
        val sdfTime = SimpleDateFormat("HH:mm:ss", Locale.getDefault())

        binding.etTime.setOnClickListener {
            val hour = calendar.get(Calendar.HOUR_OF_DAY)
            val minute = calendar.get(Calendar.MINUTE)

            TimePickerDialog(this, { _, selectedHour, selectedMinute ->
                calendar.set(Calendar.HOUR_OF_DAY, selectedHour)
                calendar.set(Calendar.MINUTE, selectedMinute)
                calendar.set(Calendar.SECOND, 0)
                binding.etTime.setText(sdfTime.format(calendar.time))
            }, hour, minute, true).show()
        }
    }

    private fun initDefaultDateTime() {
        val sdfDate = SimpleDateFormat("yyyy-MM-dd", Locale.US)
        val sdfTime = SimpleDateFormat("HH:mm:ss", Locale.getDefault())

        binding.etDate.setText(sdfDate.format(calendar.time))
        binding.etTime.setText(sdfTime.format(calendar.time))
    }

    private fun clearForm() {
        binding.etAmount.text?.clear()
        binding.dropdownCategory.text.clear()
        selectedCategoryId = null
        binding.etNote.text?.clear()

        calendar.timeInMillis = System.currentTimeMillis()
        initDefaultDateTime()

        setLoadingState(false)

        Toast.makeText(this, "Formulir dibersihkan", Toast.LENGTH_SHORT).show()
    }

    private fun saveTransaction() {
        val amountText = binding.etAmount.text.toString().trim()
        val date = binding.etDate.text.toString().trim()
        val time = binding.etTime.text.toString().trim()
        val note = binding.etNote.text.toString().trim()

        if (selectedWalletId <= 0L) {
            Toast.makeText(this, "Pilih akun keuangan sebelum menyimpan.", Toast.LENGTH_SHORT).show()
            return
        }

        if (amountText.isEmpty() || selectedCategoryId == null || date.isEmpty() || time.isEmpty()) {
            Toast.makeText(this, "Nominal, kategori, tanggal, dan waktu wajib diisi.", Toast.LENGTH_SHORT).show()
            return
        }

        val amount = amountText.toDoubleOrNull() ?: 0.0
        if (amount <= 0) {
            Toast.makeText(this, "Nominal transaksi harus lebih dari 0!", Toast.LENGTH_SHORT).show()
            return
        }

        setLoadingState(true)

        lifecycleScope.launch {
            try {
                val requestPayload = CreateTransactionRequest(
                    walletId = selectedWalletId,
                    categoryId = selectedCategoryId!!,
                    type = transactionType,
                    amount = amount,
                    date = "$date $time",
                    description = note.ifEmpty { null }
                )

                val response = apiService.createTransaction(requestPayload)

                if (response.isSuccessful && response.body()?.status == "success") {
                    val label = if (transactionType == "income") "Pemasukan" else "Pengeluaran"
                    Toast.makeText(this@AddTransactionActivity, "$label berhasil dicatat.", Toast.LENGTH_SHORT).show()
                    setResult(RESULT_OK)
                    finish()
                } else {
                    val errorBody = response.errorBody()?.string()
                    val errorMessage = if (!errorBody.isNullOrEmpty()) {
                        JSONObject(errorBody).optString("message", "Pencatatan gagal diproses.")
                    } else {
                        response.body()?.message ?: "Pencatatan gagal diproses."
                    }

                    Toast.makeText(this@AddTransactionActivity, errorMessage, Toast.LENGTH_LONG).show()
                    setLoadingState(false)
                }

            } catch (e: Exception) {
                e.printStackTrace()
                setLoadingState(false)
                Toast.makeText(this@AddTransactionActivity, "Koneksi Error: ${e.localizedMessage}", Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun setLoadingState(isLoading: Boolean) {
        if (isLoading) {
            binding.btnSave.isEnabled = false
            binding.btnSave.text = "Menyimpan pencatatan..."
        } else {
            binding.btnSave.isEnabled = true
            binding.btnSave.text = if (transactionType == "income") "Simpan Pemasukan" else "Simpan Pengeluaran"
        }
    }

    companion object {
        const val EXTRA_TRANSACTION_TYPE = "extra_transaction_type"
        const val EXTRA_WALLET_ID = "EXTRA_WALLET_ID"
    }
}