package com.example.sakubijak

import android.os.Bundle
import android.widget.Toast
import androidx.appcompat.app.AppCompatActivity
import androidx.core.widget.doOnTextChanged
import androidx.lifecycle.lifecycleScope
import com.example.sakubijak.databinding.ActivityChangePasswordBinding
import com.google.gson.JsonParser
import kotlinx.coroutines.launch

class ChangePasswordActivity : AppCompatActivity() {

    private lateinit var binding: ActivityChangePasswordBinding
    private val apiService by lazy { ApiClient.getApiService(this) }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        binding = ActivityChangePasswordBinding.inflate(layoutInflater)
        setContentView(binding.root)

        setupListeners()
        setupTextWatchers()
    }

    private fun setupListeners() {
        binding.btnBack.setOnClickListener {
            finish()
        }

        binding.btnChangePassword.setOnClickListener {
            validateAndSubmit()
        }
    }

    private fun setupTextWatchers() {
        // Otomatis bersihkan error saat user mengetik
        binding.etOldPassword.doOnTextChanged { _, _, _, _ -> binding.etOldPassword.error = null }
        binding.etNewPassword.doOnTextChanged { _, _, _, _ -> binding.etNewPassword.error = null }
        binding.etConfirmPassword.doOnTextChanged { _, _, _, _ -> binding.etConfirmPassword.error = null }
    }

    private fun validateAndSubmit() {
        val oldPassword = binding.etOldPassword.text.toString().trim()
        val newPassword = binding.etNewPassword.text.toString().trim()
        val confirmPassword = binding.etConfirmPassword.text.toString().trim()

        // 1. Validasi Input Tidak Boleh Kosong
        if (oldPassword.isEmpty()) {
            binding.etOldPassword.error = "Password lama wajib diisi"
            binding.etOldPassword.requestFocus()
            return
        }

        if (newPassword.isEmpty()) {
            binding.etNewPassword.error = "Password baru wajib diisi"
            binding.etNewPassword.requestFocus()
            return
        }

        if (confirmPassword.isEmpty()) {
            binding.etConfirmPassword.error = "Konfirmasi password wajib diisi"
            binding.etConfirmPassword.requestFocus()
            return
        }

        // 2. Validasi: Password Baru Tidak Boleh Sama dengan Password Lama
        if (oldPassword == newPassword) {
            binding.etNewPassword.error = "Password baru tidak boleh sama dengan password lama"
            binding.etNewPassword.requestFocus()
            return
        }

        // 3. Validasi Ketentuan Password Baru
        if (newPassword.length < 8) {
            binding.etNewPassword.error = "Password minimal 8 karakter"
            binding.etNewPassword.requestFocus()
            return
        }

        if (!newPassword.any { it.isUpperCase() }) {
            binding.etNewPassword.error = "Password harus mengandung minimal 1 huruf besar"
            binding.etNewPassword.requestFocus()
            return
        }

        if (!newPassword.any { it.isDigit() }) {
            binding.etNewPassword.error = "Password harus mengandung minimal 1 angka"
            binding.etNewPassword.requestFocus()
            return
        }

        // 4. Validasi Kesesuaian Konfirmasi Password
        if (newPassword != confirmPassword) {
            binding.etConfirmPassword.error = "Konfirmasi password tidak cocok"
            binding.etConfirmPassword.requestFocus()
            return
        }

        // 5. Kirim Permintaan Ubah Password ke Server
        processChangePassword(oldPassword, newPassword)
    }

    private fun processChangePassword(oldPass: String, newPass: String) {
        binding.btnChangePassword.isEnabled = false
        binding.btnChangePassword.text = "Memproses..."

        lifecycleScope.launch {
            try {
                val response = apiService.changePassword(
                    mapOf(
                        "old_password" to oldPass,
                        "new_password" to newPass
                    )
                )

                if (response.isSuccessful && response.body()?.isSuccess() == true) {
                    Toast.makeText(this@ChangePasswordActivity, "Password berhasil diperbarui.", Toast.LENGTH_SHORT).show()
                    finish()
                } else {
                    binding.btnChangePassword.isEnabled = true
                    binding.btnChangePassword.text = "Ubah Password"
                    val error = response.errorBody()?.string()
                    val message = if (!error.isNullOrBlank()) {
                        runCatching {
                            JsonParser.parseString(error).asJsonObject
                                .get("message")?.asString
                        }.getOrNull()
                    } else {
                        response.body()?.message
                    }
                    Toast.makeText(
                        this@ChangePasswordActivity,
                        message ?: "Password gagal diperbarui. Periksa password lama dan coba lagi.",
                        Toast.LENGTH_LONG
                    ).show()
                }

            } catch (e: Exception) {
                binding.btnChangePassword.isEnabled = true
                binding.btnChangePassword.text = "Ubah Password"

                Toast.makeText(
                    this@ChangePasswordActivity,
                    "Gagal mengubah password: ${e.message}",
                    Toast.LENGTH_SHORT
                ).show()
            }
        }
    }
}