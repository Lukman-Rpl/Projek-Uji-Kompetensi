package com.example.sakubijak

import okhttp3.MultipartBody
import okhttp3.RequestBody
import com.google.gson.JsonObject
import retrofit2.Response
import retrofit2.http.Body
import retrofit2.http.DELETE
import retrofit2.http.GET
import retrofit2.http.Headers
import retrofit2.http.Multipart
import retrofit2.http.POST
import retrofit2.http.PUT
import retrofit2.http.Part
import retrofit2.http.Path
import retrofit2.http.Query

// Menambahkan Header Accept JSON untuk seluruh fungsi di interface ini
interface ApiService {

    // --- AUTENTIKASI ---

    // TIDAK COCOK: Route di Laravel adalah '/auth/register'
    // @POST("register")
    // suspend fun register(
    //     @Body data: HashMap<String, String>
    // ): Response<BaseApiResponse<AuthResponse>>
    @POST("auth/register")
    suspend fun register(
        @Body data: HashMap<String, String>
    ): Response<JsonObject>

    @POST("auth/verify-otp")
    suspend fun verifyOtp(
        @Body data: Map<String, String>
    ): Response<JsonObject>

    @POST("auth/resend-otp")
    suspend fun resendOtp(
        @Body data: Map<String, String>
    ): Response<JsonObject>

    // TIDAK COCOK: Route di Laravel adalah '/auth/login'
    // @POST("login")
    // suspend fun login(
    //     @Body loginData: Map<String, String>
    // ): Response<AuthResponse>
    @POST("auth/login")
    suspend fun login(
        @Body loginData: Map<String, String>
    ): Response<AuthResponse>

    @POST("auth/google")
    suspend fun googleLogin(
        @Body request: GoogleLoginRequest
    ): Response<AuthResponse>

    @GET("auth/google/confirmation/{requestId}")
    suspend fun completeGoogleLogin(
        @Path("requestId") requestId: String
    ): Response<AuthResponse>

    @GET("auth/captcha")
    suspend fun getAuthCaptcha(): Response<JsonObject>

    @POST("auth/password/forgot")
    suspend fun requestPasswordResetOtp(
        @Body request: Map<String, String>
    ): Response<JsonObject>

    @POST("auth/password/reset")
    suspend fun resetPasswordWithOtp(
        @Body request: Map<String, String>
    ): Response<JsonObject>

    // TIDAK COCOK: Route di Laravel adalah '/auth/logout'
    // @POST("logout")
    // suspend fun logout(): Response<ApiResponseGeneric>
    @POST("auth/logout")
    suspend fun logout(): Response<ApiResponseGeneric>

    // TIDAK COCOK: Route di Laravel adalah '/auth/me'
    // @GET("me")
    // suspend fun getProfile(): Response<UserProfileResponse>
    @GET("auth/me")
    suspend fun getProfile(): Response<UserProfileResponse>

    // TIDAK COCOK: Route di Laravel adalah GET '/profile' (show) dan POST '/profile' (update)
    // @Multipart
    // @POST("profile/update")
    // suspend fun updateProfile(
    //     @Part("name") name: RequestBody,
    //     @Part("email") email: RequestBody,
    //     @Part photo: MultipartBody.Part? = null
    // ): Response<BaseApiResponse<AuthResponse>>
    @Multipart
    @POST("profile")
    suspend fun updateProfile(
        @Part("name") name: RequestBody,
        @Part("email") email: RequestBody,
        @Part photo: MultipartBody.Part? = null
    ): Response<BaseApiResponse<AuthResponse>>

    // TAMBAHAN BARU: Route GET '/profile' di Laravel
    @GET("profile")
    suspend fun showProfile(): Response<UserProfileResponse>

    // TAMBAHAN BARU: Route PUT '/profile/password' di Laravel
    @PUT("profile/password")
    suspend fun changePassword(
        @Body request: Map<String, String>
    ): Response<ApiResponseGeneric>


    // --- DASHBOARD ---
    @GET("dashboard")
    suspend fun getDashboardData(
        @Query("wallet_id") walletId: Long? = null
    ): Response<BaseApiResponse<DashboardResponse>>


    // --- WALLETS & GROUP ---
    @GET("wallets")
    suspend fun getWallets(): Response<BaseApiResponse<WalletGroupData>>

    @GET("wallets/{id}")
    suspend fun getWalletDetail(
        @Path("id") walletId: Long
    ): Response<BaseApiResponse<WalletResponse>>

    @POST("wallets")
    suspend fun createWallet(
        @Body request: CreateWalletRequest
    ): Response<BaseApiResponse<WalletResponse>>

    @POST("wallets/{id}/activate")
    suspend fun setActiveWallet(
        @Path("id") walletId: Long
    ): Response<BaseApiResponse<WalletResponse>>

    @GET("wallets/{id}/transactions")
    suspend fun getTransactionsByWallet(
        @Path("id") walletId: Long
    ): Response<BaseApiResponse<List<TransactionResponse>>>

    @POST("wallets/join")
    suspend fun joinGroup(
        @Body request: GroupJoinRequest
    ): Response<BaseApiResponse<WalletResponse>>

    @GET("wallets/{id}/invite-code")
    suspend fun getInviteCode(
        @Path("id") walletId: Long
    ): Response<BaseApiResponse<InviteCodeResponse>>


    // --- TRANSAKSI ---

    // 1. Tambah Transaksi Baru
    @POST("transactions")
    suspend fun createTransaction(
        @Body request: CreateTransactionRequest
    ): Response<TransactionUpdateResponse>

    // 4. Get List Transaksi
    @GET("transactions")
    suspend fun getTransactions(
        @Query("wallet_id") walletId: Long? = null,
        @Query("type") type: String? = null
    ): Response<BaseApiResponse<List<TransactionResponse>>>

    // TAMBAHAN BARU: Route PUT '/transactions/{id}' di Laravel
    @PUT("transactions/{id}")
    suspend fun updateTransaction(
        @Path("id") id: Long,
        @Body request: CreateTransactionRequest
    ): Response<TransactionUpdateResponse>

    // TAMBAHAN BARU: Route DELETE '/transactions/{id}' di Laravel
    @DELETE("transactions/{id}")
    suspend fun deleteTransaction(
        @Path("id") id: Long
    ): Response<ApiResponseGeneric>

    // --- LAPORAN KEUANGAN ---
    @GET("reports/monthly")
    suspend fun getMonthlyReport(
        @Query("month") month: String,
        @Query("wallet_id") walletId: Long
    ): Response<ReportResponse>

    @GET("reports/weekly")
    suspend fun getWeeklyReport(
        @Query("date") date: String,
        @Query("wallet_id") walletId: Long
    ): Response<ReportResponse>

    @GET("reports/daily")
    suspend fun getDailyReport(
        @Query("date") date: String,
        @Query("wallet_id") walletId: Long
    ): Response<ReportResponse>
    // --- TRANSFER ---
    // TIDAK COCOK: Route di Laravel adalah POST '/transactions/transfer'
    // @POST("wallets/transfer")
    // suspend fun transferBalance(
    //     @Body request: TransferRequest
    // ): Response<BaseApiResponse<TransferResultData>>
    @POST("transactions/transfer")
    suspend fun transferBalance(
        @Body request: TransferRequest
    ): Response<BaseApiResponse<TransferResultData>>

}