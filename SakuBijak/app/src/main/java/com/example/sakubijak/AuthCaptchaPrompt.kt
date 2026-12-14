package com.example.sakubijak

import android.widget.TextView
import com.google.android.material.textfield.TextInputEditText
import java.io.IOException

class AuthCaptchaPrompt(
    private val apiService: ApiService,
    private val questionView: TextView,
    private val answerView: TextInputEditText
) {
    private var challengeId: String? = null

    suspend fun refresh() {
        challengeId = null
        questionView.text = "Memuat tes CAPTCHA..."
        answerView.error = null
        answerView.text?.clear()

        val response = apiService.getAuthCaptcha()
        if (!response.isSuccessful) {
            throw IOException("CAPTCHA endpoint returned HTTP ${response.code()}")
        }

        val body = response.body() ?: throw IOException("CAPTCHA response is empty")
        val id = body.get("captcha_id")?.takeIf { it.isJsonPrimitive && !it.isJsonNull }?.asString
        val question = body.get("question")?.takeIf { it.isJsonPrimitive && !it.isJsonNull }?.asString
        if (id.isNullOrBlank() || question.isNullOrBlank()) {
            throw IOException("CAPTCHA response is invalid")
        }

        challengeId = id
        questionView.text = "$question (ketuk untuk soal baru)"
    }

    fun requestFields(): Map<String, String>? {
        val id = challengeId
        if (id.isNullOrBlank()) {
            answerView.error = "Tes CAPTCHA belum siap. Ketuk soal untuk memuat ulang."
            return null
        }

        val answer = answerView.text?.toString()?.trim().orEmpty()
        if (!answer.matches(Regex("\\d{1,2}")) || answer.toIntOrNull()?.let { it in 0..18 } != true) {
            answerView.error = "Masukkan jawaban angka 0 sampai 18"
            answerView.requestFocus()
            return null
        }

        return mapOf("captcha_id" to id, "captcha_answer" to answer)
    }
}
