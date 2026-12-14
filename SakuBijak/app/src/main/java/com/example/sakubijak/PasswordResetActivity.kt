package com.example.sakubijak

import android.os.Bundle
import android.util.Patterns
import android.view.View
import android.widget.Toast
import androidx.appcompat.app.AppCompatActivity
import androidx.lifecycle.lifecycleScope
import com.example.sakubijak.databinding.ActivityPasswordResetBinding
import com.google.gson.JsonObject
import com.google.gson.JsonParser
import kotlinx.coroutines.launch

class PasswordResetActivity : AppCompatActivity() {

    private lateinit var binding: ActivityPasswordResetBinding
    private val apiService by lazy { ApiClient.getApiService(this) }
    private lateinit var captchaPrompt: AuthCaptchaPrompt

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        binding = ActivityPasswordResetBinding.inflate(layoutInflater)
        setContentView(binding.root)

        captchaPrompt = AuthCaptchaPrompt(
            apiService,
            binding.tvCaptchaQuestion,
            binding.etCaptchaAnswer
        )
        binding.tvCaptchaQuestion.setOnClickListener { refreshCaptcha() }
        refreshCaptcha()

        binding.btnRequestResetOtp.setOnClickListener { requestOtp() }
        binding.btnResetPassword.setOnClickListener { resetPassword() }
        binding.tvResetBackToLogin.setOnClickListener { finish() }
    }

    private fun requestOtp() {
        val email = binding.etResetEmail.text?.toString()?.trim().orEmpty()
        if (!Patterns.EMAIL_ADDRESS.matcher(email).matches()) {
            binding.etResetEmail.error = "Masukkan alamat email yang valid"
            binding.etResetEmail.requestFocus()
            return
        }
        val captchaFields = captchaPrompt.requestFields() ?: return

        setLoading(true, requestingOtp = true)
        lifecycleScope.launch {
            try {
                val response = apiService.requestPasswordResetOtp(
                    mapOf("email" to email) + captchaFields
                )
                if (response.isSuccessful) {
                    binding.resetForm.visibility = View.VISIBLE
                    Toast.makeText(
                        this@PasswordResetActivity,
                        message(response.body()) ?: "Jika email terdaftar, kode OTP akan dikirim.",
                        Toast.LENGTH_LONG
                    ).show()
                } else {
                    showError(errorMessage(response.errorBody()?.string()))
                }
            } catch (error: Exception) {
                showError("Tidak dapat terhubung ke server. Periksa koneksi internet.")
            } finally {
                setLoading(false, requestingOtp = true)
                refreshCaptcha()
            }
        }
    }

    private fun resetPassword() {
        val email = binding.etResetEmail.text?.toString()?.trim().orEmpty()
        val otp = binding.etResetOtp.text?.toString()?.trim().orEmpty()
        val password = binding.etResetPassword.text?.toString().orEmpty()
        val confirmation = binding.etResetPasswordConfirmation.text?.toString().orEmpty()

        if (!otp.matches(Regex("\\d{6}"))) {
            binding.etResetOtp.error = "Masukkan kode OTP 6 digit"
            binding.etResetOtp.requestFocus()
            return
        }
        if (password.length < 8) {
            binding.etResetPassword.error = "Password minimal 8 karakter"
            binding.etResetPassword.requestFocus()
            return
        }
        if (!password.any { it.isUpperCase() } || !password.any { it.isDigit() }) {
            binding.etResetPassword.error = "Password harus memiliki huruf besar dan angka"
            binding.etResetPassword.requestFocus()
            return
        }
        if (password != confirmation) {
            binding.etResetPasswordConfirmation.error = "Konfirmasi password tidak cocok"
            binding.etResetPasswordConfirmation.requestFocus()
            return
        }
        val captchaFields = captchaPrompt.requestFields() ?: return

        setLoading(true, requestingOtp = false)
        lifecycleScope.launch {
            try {
                val response = apiService.resetPasswordWithOtp(
                    mapOf(
                        "email" to email,
                        "otp" to otp,
                        "password" to password,
                        "password_confirmation" to confirmation
                    ) + captchaFields
                )
                if (response.isSuccessful) {
                    Toast.makeText(
                        this@PasswordResetActivity,
                        message(response.body()) ?: "Password berhasil diatur ulang. Silakan login.",
                        Toast.LENGTH_LONG
                    ).show()
                    finish()
                } else {
                    showError(errorMessage(response.errorBody()?.string()))
                }
            } catch (error: Exception) {
                showError("Tidak dapat terhubung ke server. Periksa koneksi internet.")
            } finally {
                setLoading(false, requestingOtp = false)
                if (!isFinishing) refreshCaptcha()
            }
        }
    }

    private fun refreshCaptcha() {
        lifecycleScope.launch {
            try {
                captchaPrompt.refresh()
            } catch (error: Exception) {
                binding.tvCaptchaQuestion.text = "Tes CAPTCHA gagal dimuat. Ketuk untuk mencoba lagi."
                showError("Tidak dapat memuat tes CAPTCHA. Periksa koneksi lalu ketuk soal untuk mencoba lagi.")
            }
        }
    }

    private fun setLoading(loading: Boolean, requestingOtp: Boolean) {
        binding.btnRequestResetOtp.isEnabled = !loading
        binding.btnResetPassword.isEnabled = !loading
        binding.btnRequestResetOtp.text = if (loading && requestingOtp) "Mengirim..." else "Kirim ulang OTP"
        binding.btnResetPassword.text = if (loading && !requestingOtp) "Memproses..." else "Atur ulang password"
    }

    private fun showError(message: String) {
        Toast.makeText(this, message, Toast.LENGTH_LONG).show()
    }

    private fun message(body: JsonObject?): String? =
        body?.get("message")?.takeIf { !it.isJsonNull }?.asString

    private fun errorMessage(errorBody: String?): String {
        if (errorBody.isNullOrBlank()) {
            return "Permintaan gagal. Silakan coba lagi."
        }
        return try {
            val error = JsonParser.parseString(errorBody).asJsonObject
            error.get("message")?.takeIf { !it.isJsonNull }?.asString
                ?: "Permintaan gagal. Silakan coba lagi."
        } catch (error: Exception) {
            "Permintaan gagal. Silakan coba lagi."
        }
    }
}
