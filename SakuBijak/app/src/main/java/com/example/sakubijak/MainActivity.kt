package com.example.sakubijak

import android.app.Activity
import android.content.Intent
import android.os.Bundle
import android.util.Log
import android.view.View
import android.view.ViewGroup
import android.widget.Toast
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AppCompatActivity
import androidx.core.view.ViewCompat
import androidx.core.view.WindowInsetsCompat
import androidx.fragment.app.Fragment
import androidx.lifecycle.lifecycleScope
import com.bumptech.glide.Glide
import com.example.sakubijak.databinding.ActivityMainBinding
import kotlinx.coroutines.launch
import java.text.NumberFormat
import java.util.Locale

class MainActivity : AppCompatActivity() {

    companion object {
        private const val KEY_SELECTED_NAV_ITEM = "selected_nav_item"
    }

    private lateinit var binding: ActivityMainBinding
    private lateinit var apiService: ApiService
    private lateinit var prefManager: PreferenceManager

    private var isFabExpanded = false
    private var sessionExpiredListener: (() -> Unit)? = null
    private var serverStatusListener: ((AppRuntimeState.ServerStatus) -> Unit)? = null

    // Variable untuk menyimpan state dan nilai saldo aktif
    private var isBalanceVisible = true
    private var currentBalance: Double = 0.0

    val walletManagerLauncher = registerForActivityResult(
        ActivityResultContracts.StartActivityForResult()
    ) { result ->
        if (result.resultCode == Activity.RESULT_OK) {
            refreshHomeFragment()
        }
    }

    private val transactionLauncher = registerForActivityResult(
        ActivityResultContracts.StartActivityForResult()
    ) { result ->
        if (result.resultCode == Activity.RESULT_OK) {
            refreshHomeFragment()
        }
    }

    override fun onResume() {
        super.onResume()
        // Selalu perbarui saldo & data cashflow saat Activity kembali ke layar utama
        checkAndUpdateCashflow()
        setupProfileData() // Perbarui foto / info profil jika ada perubahan
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)

        prefManager = PreferenceManager(this)

        if (!checkAuthentication()) {
            return
        }

        binding = ActivityMainBinding.inflate(layoutInflater)
        setContentView(binding.root)
        applyBottomNavigationInsets()

        apiService = ApiClient.getApiService(this)

        setupBottomNavListener()
        setupFabSpeedDial()
        setupToggleBalance() // Listener untuk sembunyikan/tampilkan saldo
        setupProfileHeader()  // <-- LISTENER BARU UNTUK FOTO PROFIL
        setupRuntimeStateListeners()
        binding.tvFinancialAccounts.setOnClickListener {
            openWalletListActivity()
        }

        if (savedInstanceState == null) {
            binding.bottomNavigation.selectedItemId = R.id.nav_home
            replaceFragment(HomeFragment())
        } else {
            binding.bottomNavigation.selectedItemId =
                savedInstanceState.getInt(KEY_SELECTED_NAV_ITEM, R.id.nav_home)
        }

        loadCachedProfilePhoto()
    }

    private fun applyBottomNavigationInsets() {
        ViewCompat.setOnApplyWindowInsetsListener(binding.bottomNavigation) { view, windowInsets ->
            val bottomInset = windowInsets.getInsets(
                WindowInsetsCompat.Type.navigationBars()
            ).bottom
            val layoutParams = view.layoutParams as ViewGroup.MarginLayoutParams
            if (layoutParams.bottomMargin != bottomInset) {
                layoutParams.bottomMargin = bottomInset
                view.layoutParams = layoutParams
            }
            windowInsets
        }
        ViewCompat.requestApplyInsets(binding.bottomNavigation)
    }

    private fun loadCachedProfilePhoto() {
        val sharedPref = getSharedPreferences("sakubijak_pref", MODE_PRIVATE)
        val cachedPhoto = sharedPref.getString("user_photo_url", null)
        val imageUrl = ApiClient.resolveStorageUrl(cachedPhoto)

        Glide.with(this)
            .load(imageUrl)
            .placeholder(R.drawable.ic_default_avatar)
            .error(R.drawable.ic_default_avatar)
            .into(binding.ivProfile)
    }

    override fun onSaveInstanceState(outState: Bundle) {
        outState.putInt(KEY_SELECTED_NAV_ITEM, binding.bottomNavigation.selectedItemId)
        super.onSaveInstanceState(outState)
    }

    private fun checkAuthentication(): Boolean {
        val token = prefManager.getToken()
        if (token.isNullOrEmpty()) {
            val intent = Intent(this, LoginActivity::class.java)
            intent.flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TASK
            startActivity(intent)
            finish()
            return false
        }
        return true
    }

    /**
     * Konfigurasi Aksi Tombol / Foto Profil di Header
     */
    private fun setupProfileHeader() {
        binding.ivProfile.setOnClickListener {
            // Pindah ke ProfileFragment saat foto profil diklik
            replaceFragment(ProfileFragment())
            binding.bottomNavigation.selectedItemId = R.id.nav_profile
        }

    }

    private fun setupRuntimeStateListeners() {
        serverStatusListener = { status ->
            when (status) {
                AppRuntimeState.ServerStatus.ONLINE -> {
                    binding.tvServerStatus.text = "Server online"
                    binding.tvServerStatus.setBackgroundColor(0x3300A85A)
                }
                AppRuntimeState.ServerStatus.OFFLINE -> {
                    binding.tvServerStatus.text = "Server offline"
                    binding.tvServerStatus.setBackgroundColor(0x33D32F2F)
                }
                AppRuntimeState.ServerStatus.CHECKING -> {
                    binding.tvServerStatus.text = "Memeriksa server..."
                    binding.tvServerStatus.setBackgroundColor(0x33FFFFFF)
                }
            }
        }
        AppRuntimeState.addStatusListener(serverStatusListener!!)
        serverStatusListener?.invoke(AppRuntimeState.serverStatus)

        sessionExpiredListener = {
            val intent = Intent(this, LoginActivity::class.java).apply {
                flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TASK
                putExtra(LoginActivity.EXTRA_SESSION_EXPIRED, true)
            }
            startActivity(intent)
            finish()
        }
        AppRuntimeState.addSessionListener(sessionExpiredListener!!)
    }

    override fun onDestroy() {
        serverStatusListener?.let { AppRuntimeState.removeStatusListener(it) }
        sessionExpiredListener?.let { AppRuntimeState.removeSessionListener(it) }
        super.onDestroy()
    }

    /**
     * Menampilkan/Memuat Data Gambar Profil
     */
    private fun setupProfileData() {
        val sharedPref = getSharedPreferences("sakubijak_pref", MODE_PRIVATE)
        val cachedPhoto = sharedPref.getString("user_photo_url", null)

        if (!cachedPhoto.isNullOrEmpty()) {
            loadCachedProfilePhoto()
        }

        lifecycleScope.launch {
            try {
                val response = apiService.getProfile()
                if (response.isSuccessful) {
                    val user = response.body()?.user
                    val photoPath = user?.profilePhoto
                    val fullImageUrl = ApiClient.resolveStorageUrl(photoPath)

                    if (!fullImageUrl.isNullOrEmpty()) {
                        sharedPref.edit().putString("user_photo_url", fullImageUrl).apply()
                    }

                    Glide.with(this@MainActivity)
                        .load(fullImageUrl)
                        .placeholder(R.drawable.ic_default_avatar)
                        .error(R.drawable.ic_default_avatar)
                        .into(binding.ivProfile)
                }
            } catch (e: Exception) {
                Log.e("MainActivity", "Gagal memuat foto profil: ${e.message}")
            }
        }
    }

    private fun setupBottomNavListener() {
        binding.bottomNavigation.setOnItemSelectedListener { menuItem ->
            when (menuItem.itemId) {
                R.id.nav_home -> {
                    replaceFragment(HomeFragment())
                    true
                }
                R.id.nav_budget -> {
                    replaceFragment(BudgetFragment())
                    true
                }
                R.id.nav_report -> {
                    replaceFragment(ReportFragment())
                    true
                }
                R.id.nav_profile -> {
                    replaceFragment(ProfileFragment())
                    true
                }
                R.id.nav_input_code -> {
                    val intent = Intent(this, JoinGroupActivity::class.java)
                    walletManagerLauncher.launch(intent)
                    false
                }
                else -> false
            }
        }
    }

    private fun setupFabSpeedDial() {
        binding.fabAdd.setOnClickListener {
            if (isFabExpanded) collapseFab() else expandFab()
        }

        binding.fabOverlay.setOnClickListener {
            collapseFab()
        }

        // Action Listener untuk Transfer
        binding.fabTransfer.setOnClickListener {
            collapseFab()
            val intent = Intent(this, TransferActivity::class.java)
            transactionLauncher.launch(intent)
        }

        binding.fabIncome.setOnClickListener {
            collapseFab()
            val intent = Intent(this, AddTransactionActivity::class.java)
                .putExtra(AddTransactionActivity.EXTRA_TRANSACTION_TYPE, "income")
            transactionLauncher.launch(intent)
        }

        binding.fabExpense.setOnClickListener {
            collapseFab()
            val intent = Intent(this, AddTransactionActivity::class.java)
                .putExtra(AddTransactionActivity.EXTRA_TRANSACTION_TYPE, "expense")
            transactionLauncher.launch(intent)
        }
    }

    /**
     * Listener untuk tombol toggle mata/sensor saldo
     */
    private fun setupToggleBalance() {
        binding.ivToggleBalance.setOnClickListener {
            isBalanceVisible = !isBalanceVisible
            displayTotalBalance(currentBalance)
        }
    }

    private fun expandFab() {
        isFabExpanded = true
        binding.layoutFabTransfer.visibility = View.VISIBLE
        binding.layoutFabIncome.visibility = View.VISIBLE
        binding.layoutFabExpense.visibility = View.VISIBLE
        binding.fabOverlay.visibility = View.VISIBLE
        binding.fabAdd.animate().rotation(45f).setDuration(200).start()
    }

    private fun collapseFab() {
        isFabExpanded = false
        binding.layoutFabTransfer.visibility = View.GONE
        binding.layoutFabIncome.visibility = View.GONE
        binding.layoutFabExpense.visibility = View.GONE
        binding.fabOverlay.visibility = View.GONE
        binding.fabAdd.animate().rotation(0f).setDuration(200).start()
    }

    fun checkAndUpdateCashflow() {
        lifecycleScope.launch {
            try {
                val response = apiService.getWallets()
                if (response.isSuccessful && response.body()?.status == "success") {

                    // PERBAIKAN: Ambil properti .all dari objek WalletGroupData
                    val groupData = response.body()?.data
                    val walletList: List<WalletResponse> = groupData?.all ?: emptyList()

                    val savedActiveId = prefManager.getActiveWalletId()

                    // Cari wallet yang sedang aktif dari walletList
                    val activeWallet = walletList.find { it.id == savedActiveId }
                        ?: walletList.find { it.isActive == true }
                        ?: walletList.firstOrNull()

                    binding.tvFinancialAccounts.text = "Akun keuangan: ${walletList.size}"
                    activeWallet?.let { wallet ->
                        prefManager.saveActiveWalletId(wallet.id)

                        currentBalance = wallet.getSafeBalance()
                        displayTotalBalance(currentBalance)

                        updateCashflowCard(wallet.id)
                    }
                    if (activeWallet == null) {
                        currentBalance = 0.0
                        displayTotalBalance(currentBalance)
                        binding.tvIncome.text = formatRupiah(0.0)
                        binding.tvExpense.text = formatRupiah(0.0)
                    }
                }
            } catch (e: Exception) {
                Log.e("MainActivity", "Gagal mengambil data akun keuangan: ${e.message}")
            }
        }
    }

    fun updateCashflowCard(walletId: Long) {
        lifecycleScope.launch {
            try {
                val response = apiService.getTransactions(walletId = walletId)

                if (response.isSuccessful) {
                    val transactions: List<TransactionResponse> = response.body()?.data ?: emptyList()

                    val totalIncome = transactions
                        .filter { it.type?.equals("income", ignoreCase = true) == true }
                        .sumOf { it.amount ?: 0.0 }

                    val totalExpense = transactions
                        .filter { it.type?.equals("expense", ignoreCase = true) == true }
                        .sumOf { it.amount ?: 0.0 }

                    binding.tvIncome.text = formatRupiah(totalIncome)
                    binding.tvExpense.text = formatRupiah(totalExpense)
                } else {
                    Log.e("MainActivity", "Gagal memuat data transaksi cashflow: ${response.code()}")
                }
            } catch (e: Exception) {
                Log.e("MainActivity", "Error cashflow calculation: ${e.message}")
            }
        }
    }

    private fun displayTotalBalance(balance: Double) {
        if (isBalanceVisible) {
            binding.tvTotalBalance.text = formatRupiah(balance)
            binding.ivToggleBalance.setImageResource(android.R.drawable.ic_menu_view)
        } else {
            binding.tvTotalBalance.text = "Rp ••••••••"
            binding.ivToggleBalance.setImageResource(android.R.drawable.ic_secure)
        }
    }

    private fun formatRupiah(number: Double): String {
        val localeID = Locale("in", "ID")
        val format = NumberFormat.getCurrencyInstance(localeID).apply {
            maximumFractionDigits = 0
        }
        return format.format(number)
    }

    private fun refreshHomeFragment() {
        checkAndUpdateCashflow()
        replaceFragment(HomeFragment())
        binding.bottomNavigation.selectedItemId = R.id.nav_home
    }

    private fun replaceFragment(fragment: Fragment) {
        supportFragmentManager.beginTransaction()
            .replace(R.id.fragment_container, fragment)
            .commit()
    }

    fun openWalletManager() {
        val intent = Intent(this, WalletListActivity::class.java)
        walletManagerLauncher.launch(intent)
    }

    fun openReportActivity() {
        replaceFragment(ReportFragment())
        binding.bottomNavigation.selectedItemId = R.id.nav_report
    }

    fun openWalletListActivity() {
        val intent = Intent(this, WalletListActivity::class.java)
        walletManagerLauncher.launch(intent)
    }
}