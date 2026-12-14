package com.example.sakubijak

import android.content.Intent
import android.os.Bundle
import android.os.CountDownTimer
import android.widget.Toast
import androidx.appcompat.app.AppCompatActivity
import androidx.lifecycle.lifecycleScope
import com.example.sakubijak.databinding.ActivityOtpVerificationBinding
import com.google.gson.JsonObject
import kotlinx.coroutines.launch

class OtpVerificationActivity : AppCompatActivity() {

    private lateinit var binding: ActivityOtpVerificationBinding
    private lateinit var apiService: ApiService
    private lateinit var prefManager: PreferenceManager
    private lateinit var captchaPrompt: AuthCaptchaPrompt
    private lateinit var email: String
    private var resendTimer: CountDownTimer? = null
    private var otpLockoutTimer: CountDownTimer? = null
    private var isLoading = false
    private var resendAvailableAt = 0L
    private var otpVerificationLockedUntil = 0L

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)

        binding = ActivityOtpVerificationBinding.inflate(layoutInflater)
        setContentView(binding.root)

        prefManager = PreferenceManager(this)
        email = intent.getStringExtra(EXTRA_EMAIL)
            ?: prefManager.getPendingVerificationEmail().orEmpty()
        if (email.isBlank()) {
            Toast.makeText(this, "Email tidak ditemukan. Silakan daftar kembali.", Toast.LENGTH_LONG).show()
            finish()
            return
        }
        prefManager.setPendingVerificationEmail(email)

        binding.tvOtpEmail.text = email
        intent.getStringExtra(EXTRA_NOTICE)?.let(::showError)
        apiService = ApiClient.getApiService(this)
        captchaPrompt = AuthCaptchaPrompt(
            apiService,
            binding.tvCaptchaQuestion,
            binding.etCaptchaAnswer
        )
        binding.tvCaptchaQuestion.setOnClickListener { refreshCaptcha() }
        refreshCaptcha()
        resendAvailableAt = prefManager.getOtpResendAvailableAt()
        otpVerificationLockedUntil = prefManager.getOtpVerificationLockedUntil()
        if (otpVerificationLockedUntil > System.currentTimeMillis()) {
            startOtpLockout(
                (otpVerificationLockedUntil - System.currentTimeMillis() + 999L) / 1_000L
            )
        } else {
            prefManager.setOtpVerificationLockedUntil(0L)
        }
        updateResendButton()

        binding.btnVerifyOtp.setOnClickListener { verifyOtp() }
        binding.btnResendOtp.setOnClickListener { resendOtp() }
        binding.tvBackToLogin.setOnClickListener { finish() }
    }

    override fun onDestroy() {
        resendTimer?.cancel()
        otpLockoutTimer?.cancel()
        super.onDestroy()
    }

    private fun verifyOtp() {
        val otp = binding.etOtp.text?.toString()?.trim().orEmpty()
        if (!otp.matches(Regex("\\d{6}"))) {
            binding.etOtp.error = "Masukkan 6 digit kode OTP"
            binding.etOtp.requestFocus()
            return
        }
        val captchaFields = captchaPrompt.requestFields() ?: return

        setLoading(true)
        lifecycleScope.launch {
            try {
                val response = apiService.verifyOtp(
                    mapOf("email" to email, "otp" to otp) + captchaFields
                )
                val body = response.body()
                if (response.isSuccessful && body != null) {
                    val payload = getPayload(body)
                    val token = getString(payload, "token") ?: getString(body, "token")
                    if (token.isNullOrBlank()) {
                        showError("Verifikasi berhasil tetapi token tidak ditemukan.")
                        return@launch
                    }

                    prefManager.saveAuthToken(token)
                    prefManager.clearPendingVerification()
                    val wallet = payload.get("wallet")
                        ?.takeIf { it.isJsonObject }
                        ?.asJsonObject
                    wallet?.get("id")
                        ?.takeIf { !it.isJsonNull }
                        ?.asLong
                        ?.takeIf { it > 0L }
                        ?.let(prefManager::saveActiveWalletId)

                    Toast.makeText(
                        this@OtpVerificationActivity,
                        getString(payload, "message") ?: getString(body, "message") ?: "Email berhasil diverifikasi.",
                        Toast.LENGTH_SHORT
                    ).show()
                    navigateToMain()
                } else {
                    val errorJson = response.errorBody()?.string()
                    val errorCode = readErrorField(errorJson, "code")
                    if (errorCode == OTP_LOCKOUT_ERROR_CODE) {
                        startOtpLockout(readRetryAfter(errorJson) ?: DEFAULT_OTP_LOCKOUT_SECONDS)
                    }
                    showError(otpVerificationError(response.code(), errorCode, errorJson))
                }
            } catch (e: Exception) {
                showError("Tidak dapat terhubung ke server. Periksa koneksi internet.")
            } finally {
                setLoading(false)
                if (!isFinishing) refreshCaptcha()
            }
        }
    }

    private fun resendOtp() {
        val captchaFields = captchaPrompt.requestFields() ?: return
        setLoading(true)
        lifecycleScope.launch {
            try {
                val response = apiService.resendOtp(mapOf("email" to email) + captchaFields)
                if (response.isSuccessful) {
                    resendAvailableAt = System.currentTimeMillis() + RESEND_COOLDOWN_MS
                    prefManager.setOtpResendAvailableAt(resendAvailableAt)
                    updateResendButton()
                    val body = response.body()
                    Toast.makeText(
                        this@OtpVerificationActivity,
                        body?.let { getString(getPayload(it), "message") ?: getString(it, "message") }
                            ?: "Kode OTP baru telah dikirim.",
                        Toast.LENGTH_LONG
                    ).show()
                } else {
                    val errorJson = response.errorBody()?.string()
                    val errorCode = readErrorField(errorJson, "code")
                    if (errorCode == OTP_LOCKOUT_ERROR_CODE) {
                        startOtpLockout(readRetryAfter(errorJson) ?: DEFAULT_OTP_LOCKOUT_SECONDS)
                    } else if (response.code() == 429) {
                        resendAvailableAt = System.currentTimeMillis() + RESEND_COOLDOWN_MS
                        prefManager.setOtpResendAvailableAt(resendAvailableAt)
                        updateResendButton()
                    }
                    val message = when {
                        response.code() == 429 ->
                            readErrorMessage(errorJson) ?: "Terlalu banyak permintaan. Tunggu beberapa saat sebelum mencoba lagi."
                        response.code() >= 500 && isOtpDeliveryFailure(errorCode) ->
                            readErrorMessage(errorJson) ?: "Email OTP gagal dikirim. Silakan coba kirim ulang nanti."
                        else -> readErrorMessage(errorJson) ?: "Gagal mengirim ulang kode OTP."
                    }
                    showError(message)
                }
            } catch (e: Exception) {
                showError("Tidak dapat terhubung ke server. Periksa koneksi internet.")
            } finally {
                setLoading(false)
                if (!isFinishing) refreshCaptcha()
            }
        }
    }

    private fun refreshCaptcha() {
        lifecycleScope.launch {
            try {
                captchaPrompt.refresh()
            } catch (e: Exception) {
                binding.tvCaptchaQuestion.text = "Tes CAPTCHA gagal dimuat. Ketuk untuk mencoba lagi."
                showError("Tidak dapat memuat tes CAPTCHA. Periksa koneksi lalu ketuk soal untuk mencoba lagi.")
            }
        }
    }

    private fun setLoading(isLoading: Boolean) {
        this.isLoading = isLoading
        val isLockedOut = otpVerificationLockedUntil > System.currentTimeMillis()
        binding.etOtp.isEnabled = !isLoading && !isLockedOut
        binding.btnVerifyOtp.isEnabled = !isLoading && !isLockedOut
        binding.btnResendOtp.isEnabled =
            !isLoading && !isLockedOut && resendAvailableAt <= System.currentTimeMillis()
        binding.btnVerifyOtp.text = if (isLoading) "Memproses..." else "Verifikasi OTP"
    }

    private fun updateResendButton() {
        resendTimer?.cancel()
        val lockoutRemaining = otpVerificationLockedUntil - System.currentTimeMillis()
        if (lockoutRemaining > 0L) {
            updateOtpLockoutUi(lockoutRemaining)
            return
        }

        val remaining = resendAvailableAt - System.currentTimeMillis()
        if (remaining <= 0L) {
            binding.btnResendOtp.text = "Kirim ulang kode"
            binding.btnResendOtp.isEnabled = !isLoading
            return
        }

        binding.btnResendOtp.isEnabled = false
        resendTimer = object : CountDownTimer(remaining, 1_000L) {
            override fun onTick(millisUntilFinished: Long) {
                if (otpVerificationLockedUntil > System.currentTimeMillis()) return
                binding.btnResendOtp.text =
                    "Kirim ulang kode (${(millisUntilFinished + 999L) / 1_000L} dtk)"
            }

            override fun onFinish() {
                resendAvailableAt = 0L
                prefManager.setOtpResendAvailableAt(0L)
                updateResendButton()
            }
        }.start()
    }

    private fun startOtpLockout(retryAfterSeconds: Long) {
        otpLockoutTimer?.cancel()
        val durationSeconds = retryAfterSeconds.coerceAtLeast(1L)
        otpVerificationLockedUntil = System.currentTimeMillis() + durationSeconds * 1_000L
        prefManager.setOtpVerificationLockedUntil(otpVerificationLockedUntil)
        updateOtpLockoutUi(durationSeconds * 1_000L)

        otpLockoutTimer = object : CountDownTimer(durationSeconds * 1_000L, 1_000L) {
            override fun onTick(millisUntilFinished: Long) {
                updateOtpLockoutUi(millisUntilFinished)
            }

            override fun onFinish() {
                otpVerificationLockedUntil = 0L
                prefManager.setOtpVerificationLockedUntil(0L)
                binding.tvOtpDescription.text = OTP_DESCRIPTION
                setLoading(isLoading)
                updateResendButton()
            }
        }.start()
    }

    private fun updateOtpLockoutUi(remainingMillis: Long) {
        val remainingSeconds = (remainingMillis + 999L) / 1_000L
        binding.tvOtpDescription.text =
            "Terlalu banyak percobaan kode OTP. Coba lagi dalam $remainingSeconds detik."
        binding.etOtp.isEnabled = false
        binding.btnVerifyOtp.isEnabled = false
        binding.btnResendOtp.isEnabled = false
        binding.btnResendOtp.text = "Tunggu ${remainingSeconds} dtk"
    }

    private fun otpVerificationError(statusCode: Int, code: String?, errorJson: String?): String {
        val normalizedCode = code?.lowercase().orEmpty()
        return when {
            statusCode == 429 || statusCode == 423 || isTooManyAttempts(normalizedCode) ->
                readErrorMessage(errorJson) ?: "Terlalu banyak percobaan kode. Tunggu sebelum mencoba lagi."
            statusCode == 410 || normalizedCode.contains("expir") ->
                readErrorMessage(errorJson) ?: "Kode OTP sudah kedaluwarsa. Kirim ulang kode untuk melanjutkan."
            normalizedCode.contains("invalid") || normalizedCode.contains("mismatch") || statusCode == 422 ->
                readErrorMessage(errorJson) ?: "Kode OTP salah. Periksa kembali 6 digit kode Anda."
            statusCode >= 500 && isOtpDeliveryFailure(normalizedCode) ->
                readErrorMessage(errorJson) ?: "Email OTP gagal dikirim. Tekan kirim ulang untuk mencoba lagi."
            else -> readErrorMessage(errorJson) ?: "Verifikasi OTP gagal. Silakan coba lagi."
        }
    }

    private fun isTooManyAttempts(code: String): Boolean =
        code.contains("attempt") &&
            (code.contains("exceed") || code.contains("limit") || code.contains("too_many"))

    private fun isOtpDeliveryFailure(code: String?): Boolean {
        val normalized = code?.lowercase().orEmpty()
        return normalized == "otp_delivery_failed" ||
            (normalized.contains("otp") &&
                (normalized.contains("delivery") || normalized.contains("send") || normalized.contains("mail")))
    }

    private fun showError(message: String) {
        Toast.makeText(this, message, Toast.LENGTH_LONG).show()
    }

    private fun getPayload(response: JsonObject): JsonObject =
        response.get("data")?.takeIf { it.isJsonObject }?.asJsonObject ?: response

    private fun getString(json: JsonObject, key: String): String? =
        json.get(key)?.takeIf { !it.isJsonNull }?.asString

    private fun readErrorMessage(errorJson: String?): String? {
        if (errorJson.isNullOrBlank()) return null
        return try {
            val root = com.google.gson.JsonParser.parseString(errorJson).asJsonObject
            getString(getPayload(root), "message") ?: getString(root, "message")
        } catch (e: Exception) {
            null
        }
    }

    private fun readErrorField(errorJson: String?, field: String): String? {
        if (errorJson.isNullOrBlank()) return null
        return try {
            val root = com.google.gson.JsonParser.parseString(errorJson).asJsonObject
            getString(root, field) ?: getString(getPayload(root), field)
        } catch (e: Exception) {
            null
        }
    }

    private fun readRetryAfter(errorJson: String?): Long? {
        if (errorJson.isNullOrBlank()) return null
        return try {
            val root = com.google.gson.JsonParser.parseString(errorJson).asJsonObject
            val value = root.get("retry_after")
                ?.takeIf { it.isJsonPrimitive && !it.isJsonNull }
                ?: getPayload(root).get("retry_after")
                    ?.takeIf { it.isJsonPrimitive && !it.isJsonNull }
            value?.asLong?.takeIf { it > 0L }
        } catch (e: Exception) {
            null
        }
    }

    private fun navigateToMain() {
        startActivity(Intent(this, MainActivity::class.java).apply {
            flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TASK
        })
        finish()
    }

    companion object {
        const val EXTRA_EMAIL = "extra_otp_email"
        const val EXTRA_NOTICE = "extra_otp_notice"
        const val RESEND_COOLDOWN_MS = 60_000L
        private const val DEFAULT_OTP_LOCKOUT_SECONDS = 300L
        private const val OTP_LOCKOUT_ERROR_CODE = "otp_too_many_attempts"
        private const val OTP_DESCRIPTION = "Masukkan kode 6 digit yang kami kirim ke email ini."
    }
}