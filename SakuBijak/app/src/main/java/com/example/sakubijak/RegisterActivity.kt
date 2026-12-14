package com.example.sakubijak

import android.content.Intent
import android.os.Bundle
import android.util.Patterns
import android.widget.Toast
import androidx.appcompat.app.AppCompatActivity
import androidx.lifecycle.lifecycleScope
import com.example.sakubijak.databinding.ActivityRegisterBinding
import com.google.gson.JsonObject
import kotlinx.coroutines.launch
import org.json.JSONObject

class RegisterActivity : AppCompatActivity() {

    private lateinit var binding: ActivityRegisterBinding
    private lateinit var prefManager: PreferenceManager
    private lateinit var apiService: ApiService
    private lateinit var captchaPrompt: AuthCaptchaPrompt

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)

        prefManager = PreferenceManager(this)

        if (!prefManager.getToken().isNullOrEmpty()) {
            navigateToMain()
            return
        }

        binding = ActivityRegisterBinding.inflate(layoutInflater)
        setContentView(binding.root)

        apiService = ApiClient.getApiService(this)
        captchaPrompt = AuthCaptchaPrompt(
            apiService,
            binding.tvCaptchaQuestion,
            binding.etCaptchaAnswer
        )
        binding.tvCaptchaQuestion.setOnClickListener { refreshCaptcha() }
        refreshCaptcha()

        binding.btnRegister.setOnClickListener {
            handleRegister()
        }

        binding.tvLoginLink.setOnClickListener {
            val intent = Intent(this, LoginActivity::class.java)
            startActivity(intent)
            finish()
        }
    }

    private fun handleRegister() {
        val name = binding.etName.text.toString().trim()
        val email = binding.etEmail.text.toString().trim()
        val password = binding.etPassword.text.toString().trim()

        // 1. Validasi Input Sisi Android
        if (name.isEmpty()) {
            binding.etName.error = "Nama lengkap wajib diisi!"
            binding.etName.requestFocus()
            return
        }

        if (email.isEmpty() || !Patterns.EMAIL_ADDRESS.matcher(email).matches()) {
            binding.etEmail.error = "Masukkan email yang valid!"
            binding.etEmail.requestFocus()
            return
        }

        if (password.length < 6) {
            binding.etPassword.error = "Password minimal 6 karakter!"
            binding.etPassword.requestFocus()
            return
        }
        val captchaFields = captchaPrompt.requestFields() ?: return

        // 2. Loading State
        binding.btnRegister.isEnabled = false
        binding.btnRegister.text = "Mendaftarkan..."

        // 3. Kirim ke Server
        lifecycleScope.launch {
            try {
                val registerData = hashMapOf(
                    "name" to name,
                    "email" to email,
                    "password" to password
                ).apply { putAll(captchaFields) }

                val response = apiService.register(registerData)

                if (response.isSuccessful && response.body() != null) {
                    val responseBody = response.body()!!
                    val payload = getPayload(responseBody)
                    val requiresVerification = payload.get("requires_verification")
                        ?.takeIf { !it.isJsonNull }
                        ?.asBoolean == true

                    if (response.code() == 202 || requiresVerification) {
                        prefManager.setPendingVerificationEmail(email)
                        prefManager.setOtpResendAvailableAt(
                            System.currentTimeMillis() + OtpVerificationActivity.RESEND_COOLDOWN_MS
                        )
                        Toast.makeText(
                            this@RegisterActivity,
                            getMessage(responseBody) ?: "Kode OTP telah dikirim ke email Anda.",
                            Toast.LENGTH_LONG
                        ).show()
                        startActivity(
                            Intent(this@RegisterActivity, OtpVerificationActivity::class.java)
                                .putExtra(OtpVerificationActivity.EXTRA_EMAIL, email)
                        )
                        finish()
                    } else {
                        resetRegisterButton("Respons registrasi tidak sesuai. Silakan coba lagi.")
                    }
                } else {
                    // Ambil pesan error dari errorBody jika status HTTP 4xx / 5xx
                    val errorJson = response.errorBody()?.string()
                    val errorCode = parseErrorField(errorJson, "code")
                    val errorMessage = parseErrorMessage(errorJson) ?: "Pendaftaran gagal"
                    if (response.code() >= 500 && isOtpDeliveryFailure(errorCode)) {
                        openOtpScreen(email, errorMessage)
                    } else {
                        resetRegisterButton(errorMessage)
                    }
                }

            } catch (e: Exception) {
                e.printStackTrace()
                resetRegisterButton("Tidak dapat terhubung ke server. Periksa koneksi internet.")
            } finally {
                refreshCaptcha()
            }
        }
    }

    private fun refreshCaptcha() {
        lifecycleScope.launch {
            try {
                captchaPrompt.refresh()
            } catch (e: Exception) {
                binding.tvCaptchaQuestion.text = "Tes CAPTCHA gagal dimuat. Ketuk untuk mencoba lagi."
                Toast.makeText(
                    this@RegisterActivity,
                    "Tidak dapat memuat tes CAPTCHA. Periksa koneksi lalu ketuk soal untuk mencoba lagi.",
                    Toast.LENGTH_LONG
                ).show()
            }
        }
    }

    /**
     * Helper untuk membaca pesan error JSON dari Laravel saat response gagal (HTTP 422/400/500)
     */
    private fun parseErrorMessage(errorJson: String?): String? {
        if (errorJson.isNullOrEmpty()) return null
        return try {
            val jsonObject = JSONObject(errorJson)
            if (jsonObject.has("message")) {
                jsonObject.getString("message")
            } else {
                null
            }
        } catch (e: Exception) {
            null
        }
    }

    private fun parseErrorField(errorJson: String?, field: String): String? {
        if (errorJson.isNullOrEmpty()) return null
        return try {
            val jsonObject = JSONObject(errorJson)
            jsonObject.optString(field).takeIf { it.isNotEmpty() }
                ?: jsonObject.optJSONObject("data")?.optString(field)?.takeIf { it.isNotEmpty() }
        } catch (e: Exception) {
            null
        }
    }

    private fun isOtpDeliveryFailure(code: String?): Boolean {
        val normalized = code?.lowercase().orEmpty()
        return normalized == "otp_delivery_failed" ||
            (normalized.contains("otp") &&
                (normalized.contains("delivery") || normalized.contains("send") || normalized.contains("mail")))
    }

    private fun getPayload(response: JsonObject): JsonObject =
        response.get("data")
            ?.takeIf { it.isJsonObject }
            ?.asJsonObject
            ?: response

    private fun getMessage(response: JsonObject): String? =
        getPayload(response).get("message")
            ?.takeIf { !it.isJsonNull }
            ?.asString
            ?: response.get("message")?.takeIf { !it.isJsonNull }?.asString

    private fun openOtpScreen(email: String, message: String) {
        prefManager.setPendingVerificationEmail(email)
        startActivity(
            Intent(this, OtpVerificationActivity::class.java)
                .putExtra(OtpVerificationActivity.EXTRA_EMAIL, email)
                .putExtra(OtpVerificationActivity.EXTRA_NOTICE, message)
        )
        finish()
    }

    private fun resetRegisterButton(message: String) {
        binding.btnRegister.isEnabled = true
        binding.btnRegister.text = "Daftar Sekarang"
        Toast.makeText(this, message, Toast.LENGTH_LONG).show()
    }

    private fun navigateToMain() {
        val intent = Intent(this, MainActivity::class.java)
        intent.flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TASK
        startActivity(intent)
        finish()
    }
}