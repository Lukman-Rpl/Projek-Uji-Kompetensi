package com.example.sakubijak

import com.google.gson.annotations.SerializedName

data class GoogleLoginRequest(
    @SerializedName("id_token")
    val idToken: String,
    @SerializedName("captcha_id")
    val captchaId: String,
    @SerializedName("captcha_answer")
    val captchaAnswer: String
)