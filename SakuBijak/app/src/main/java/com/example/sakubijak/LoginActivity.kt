package com.example.sakubijak

import android.content.Intent
import android.os.Bundle
import android.widget.Toast
import androidx.appcompat.app.AppCompatActivity
import androidx.appcompat.app.AlertDialog
import androidx.lifecycle.lifecycleScope
import com.example.sakubijak.databinding.ActivityLoginBinding
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.Job
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import org.json.JSONObject
import java.io.IOException

class LoginActivity : AppCompatActivity() {
    companion object {
        const val EXTRA_SESSION_EXPIRED = "session_expired"
        private const val GOOGLE_CONFIRMATION_POLL_INTERVAL_MS = 5_000L
        private const val GOOGLE_CONFIRMATION_POLL_ATTEMPTS = 180
    }

    private lateinit var binding: ActivityLoginBinding
    private lateinit var apiService: ApiService
    private lateinit var prefManager: PreferenceManager
    private lateinit var googleAuthManager: GoogleAuthManager
    private lateinit var captchaPrompt: AuthCaptchaPrompt
    private var googleConfirmationJob: Job? = null
    private var googleConfirmationDialog: AlertDialog? = null

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)

        binding = ActivityLoginBinding.inflate(layoutInflater)
        setContentView(binding.root)

        prefManager = PreferenceManager(this)
        apiService = ApiClient.getApiService(this)
        googleAuthManager = GoogleAuthManager(this)
        captchaPrompt = AuthCaptchaPrompt(
            apiService,
            binding.tvCaptchaQuestion,
            binding.etCaptchaAnswer
        )
        binding.tvCaptchaQuestion.setOnClickListener { refreshCaptcha() }
        refreshCaptcha()

        if (intent.getBooleanExtra(EXTRA_SESSION_EXPIRED, false)) {
            Toast.makeText(
                this,
                "Sesi telah berakhir. Silakan login kembali.",
                Toast.LENGTH_LONG
            ).show()
        }

        setupListeners()
    }

    private fun setupListeners() {
        binding.btnLogin.setOnClickListener {
            handleLogin()
        }

        binding.btnGoogleLogin.setOnClickListener {
            handleGoogleLogin()
        }

        binding.tvRegister.setOnClickListener {
            startActivity(Intent(this, RegisterActivity::class.java))
        }

        binding.tvForgotPassword.setOnClickListener {
            startActivity(Intent(this, PasswordResetActivity::class.java))
        }
    }

    private fun handleLogin() {
        val email = binding.etEmail.text.toString().trim()
        val password = binding.etPassword.text.toString().trim()

        if (email.isEmpty() || password.isEmpty()) {
            Toast.makeText(this, "Email dan password wajib diisi!", Toast.LENGTH_SHORT).show()
            return
        }
        val captchaFields = captchaPrompt.requestFields() ?: return

        setLoadingState(true, isGoogle = false)

        lifecycleScope.launch {
            try {
                val loginData = hashMapOf(
                    "email" to email,
                    "password" to password
                ).apply { putAll(captchaFields) }

                val response = apiService.login(loginData)
                val body = response.body()
                val errorJson = response.errorBody()?.string()

                if (response.isSuccessful &&
                    body?.code != "email_not_verified" &&
                    body?.requiresVerification != true &&
                    body?.isSuccessfulAuth() == true
                ) {
                    processAuthSuccess(body)
                } else {
                    if (body?.code == "email_not_verified" || body?.requiresVerification == true ||
                        parseErrorField(errorJson, "code") == "email_not_verified"
                    ) {
                        prefManager.setPendingVerificationEmail(email)
                        setLoadingState(false, isGoogle = false)
                        startActivity(
                            Intent(this@LoginActivity, OtpVerificationActivity::class.java)
                                .putExtra(OtpVerificationActivity.EXTRA_EMAIL, email)
                                .putExtra(
                                    OtpVerificationActivity.EXTRA_NOTICE,
                                    "Email belum diverifikasi. Anda dapat meminta kode OTP baru."
                                )
                        )
                    } else {
                        val errorMessage = parseErrorField(errorJson, "message")
                            ?: body?.message
                            ?: "Email atau password salah!"
                        resetButtons(errorMessage)
                    }
                }

            } catch (e: Exception) {
                e.printStackTrace()
                resetButtons("Gagal terhubung ke server: ${e.localizedMessage ?: "Cek koneksi internet Anda"}")
            } finally {
                refreshCaptcha()
            }
        }
    }

    private fun handleGoogleLogin() {
        val captchaFields = captchaPrompt.requestFields() ?: return
        setLoadingState(true, isGoogle = true)

        googleConfirmationJob = lifecycleScope.launch {
            try {
                val idToken = googleAuthManager.signInWithGoogle()

                if (!idToken.isNullOrEmpty()) {
                    val request = GoogleLoginRequest(
                        idToken = idToken,
                        captchaId = captchaFields.getValue("captcha_id"),
                        captchaAnswer = captchaFields.getValue("captcha_answer")
                    )
                    val response = apiService.googleLogin(request)
                    val body = response.body()

                    if (response.isSuccessful && body?.requiresConfirmation == true) {
                        val confirmationId = body.confirmationId
                        if (confirmationId.isNullOrBlank()) {
                            throw IOException("ID konfirmasi login tidak ditemukan.")
                        }
                        waitForGoogleConfirmation(confirmationId)
                    } else if (response.isSuccessful && !body?.token.isNullOrBlank()) {
                        processAuthSuccess(body!!)
                    } else {
                        val errorMessage = body?.message ?: "Gagal memproses autentikasi Google di server"
                        resetButtons(errorMessage)
                    }
                } else {
                    resetButtons("Batal atau gagal mendapatkan autentikasi Google.")
                }
            } catch (e: CancellationException) {
                throw e
            } catch (e: Exception) {
                e.printStackTrace()
                resetButtons("Error Google Login: ${e.localizedMessage ?: "Terjadi kesalahan"}")
            } finally {
                googleConfirmationJob = null
                if (!isFinishing) {
                    setLoadingState(false, isGoogle = false)
                    refreshCaptcha()
                }
            }
        }
    }

    private suspend fun waitForGoogleConfirmation(requestId: String) {
        val dialog = AlertDialog.Builder(this)
            .setTitle("Konfirmasi di Gmail")
            .setMessage("Kami mengirim permintaan ke email akun Google Anda. Buka Gmail, tekan “Ya, ini saya”, lalu kembali ke aplikasi.")
            .setNegativeButton("Batalkan", null)
            .create()
        googleConfirmationDialog = dialog
        dialog.setCancelable(false)
        dialog.setCanceledOnTouchOutside(false)
        dialog.setOnShowListener {
            dialog.getButton(AlertDialog.BUTTON_NEGATIVE).setOnClickListener {
                googleConfirmationJob?.cancel()
                dialog.dismiss()
            }
        }
        dialog.show()

        try {
            repeat(GOOGLE_CONFIRMATION_POLL_ATTEMPTS) {
                delay(GOOGLE_CONFIRMATION_POLL_INTERVAL_MS)
                val response = apiService.completeGoogleLogin(requestId)
                val body = response.body()

                if (response.code() == 202) {
                    return@repeat
                }
                if (response.isSuccessful && !body?.token.isNullOrBlank()) {
                    processAuthSuccess(body!!)
                    return
                }

                val message = body?.message
                    ?: parseErrorField(response.errorBody()?.string(), "message")
                    ?: "Konfirmasi login tidak dapat diselesaikan. Silakan coba lagi."
                throw IOException(message)
            }

            Toast.makeText(
                this,
                "Waktu konfirmasi habis. Silakan mulai login Google kembali.",
                Toast.LENGTH_LONG
            ).show()
        } finally {
            if (dialog.isShowing) dialog.dismiss()
            googleConfirmationDialog = null
        }
    }

    private fun refreshCaptcha() {
        lifecycleScope.launch {
            try {
                captchaPrompt.refresh()
            } catch (e: Exception) {
                binding.tvCaptchaQuestion.text = "Tes CAPTCHA gagal dimuat. Ketuk untuk mencoba lagi."
                Toast.makeText(
                    this@LoginActivity,
                    "Tidak dapat memuat tes CAPTCHA. Periksa koneksi lalu ketuk soal untuk mencoba lagi.",
                    Toast.LENGTH_LONG
                ).show()
            }
        }
    }

    private fun processAuthSuccess(authResponse: AuthResponse) {
        val rawToken = authResponse.token

        if (!rawToken.isNullOrEmpty()) {
            prefManager.saveAuthToken(rawToken)
            prefManager.clearPendingVerification()

            authResponse.wallet?.id?.let { walletId ->
                if (walletId > 0L) {
                    prefManager.saveActiveWalletId(walletId)
                }
            }

            val message = authResponse.message?.ifEmpty { "Login berhasil!" } ?: "Login berhasil!"
            Toast.makeText(this@LoginActivity, message, Toast.LENGTH_SHORT).show()

            navigateToMain()
        } else {
            resetButtons("Token autentikasi tidak ditemukan.")
        }
    }

    private fun parseErrorField(errorJson: String?, field: String): String? {
        if (errorJson.isNullOrEmpty()) return null
        return try {
            val root = JSONObject(errorJson)
            val data = root.optJSONObject("data")
            root.optString(field).takeIf { it.isNotEmpty() }
                ?: data?.optString(field)?.takeIf { it.isNotEmpty() }
        } catch (_: Exception) {
            null
        }
    }

    private fun setLoadingState(isLoading: Boolean, isGoogle: Boolean) {
        binding.btnLogin.isEnabled = !isLoading
        binding.btnGoogleLogin.isEnabled = !isLoading

        if (isLoading) {
            binding.btnLogin.text = if (!isGoogle) "Mohon tunggu..." else "Login"
            binding.btnGoogleLogin.text = if (isGoogle) "Mohon tunggu..." else "Login dengan Google"
        } else {
            binding.btnLogin.text = "Login"
            binding.btnGoogleLogin.text = "Login dengan Google"
        }
    }

    private fun resetButtons(errorMessage: String) {
        setLoadingState(false, isGoogle = false)
        Toast.makeText(this, errorMessage, Toast.LENGTH_SHORT).show()
    }

    private fun navigateToMain() {
        val intent = Intent(this, MainActivity::class.java).apply {
            flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TASK
        }

        startActivity(intent)
        overridePendingTransition(0, 0)
        finish()
    }

    override fun onDestroy() {
        googleConfirmationJob?.cancel()
        googleConfirmationDialog?.dismiss()
        super.onDestroy()
    }
}