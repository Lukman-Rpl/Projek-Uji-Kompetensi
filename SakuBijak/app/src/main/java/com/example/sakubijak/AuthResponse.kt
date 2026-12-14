package com.example.sakubijak

import com.google.gson.JsonElement
import com.google.gson.JsonPrimitive
import com.google.gson.annotations.SerializedName

data class AuthResponse(
    @SerializedName("status")
    val status: JsonElement? = null,

    @SerializedName("message")
    val message: String? = null,

    @SerializedName("token")
    val token: String? = null,

    @SerializedName("user")
    val user: UserData? = null,

    @SerializedName("wallet")
    val wallet: WalletResponse? = null,

    @SerializedName("code")
    val code: String? = null,

    @SerializedName("requires_verification")
    val requiresVerification: Boolean = false,

    @SerializedName("requires_confirmation")
    val requiresConfirmation: Boolean = false,

    @SerializedName("confirmation_id")
    val confirmationId: String? = null
) {
    fun isSuccessfulAuth(): Boolean {
        val result = status as? JsonPrimitive ?: return !token.isNullOrBlank()
        return when {
            result.isBoolean -> result.asBoolean
            result.isString -> result.asString.equals("success", ignoreCase = true)
            else -> !token.isNullOrBlank()
        }
    }
}

data class UserData(
    @SerializedName("id")
    val id: Int = 0,

    @SerializedName("name")
    val name: String = "",

    @SerializedName("email")
    val email: String = "",

    // GANTI 'profile_photo_url' MENJADI 'profile_photo'
    @SerializedName("profile_photo")
    val profilePhoto: String?,

    @SerializedName("google_id")
    val googleId: String?
)

 