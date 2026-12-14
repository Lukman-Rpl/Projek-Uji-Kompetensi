package com.example.sakubijak

/**/import android.content.Context
import android.net.Uri
import okhttp3.Interceptor
import okhttp3.OkHttpClient
import okhttp3.logging.HttpLoggingInterceptor
import retrofit2.Retrofit
import retrofit2.converter.gson.GsonConverterFactory
import java.io.IOException
import java.util.concurrent.TimeUnit

object ApiClient {
 
    val BASE_URL = BuildConfig.API_BASE_URL

    fun resolveStorageUrl(photoPath: String?): String? {
        val value = photoPath?.trim()?.takeIf { it.isNotEmpty() } ?: return null
        val uri = Uri.parse(value)
        val encodedPath = uri.encodedPath.orEmpty()
        val storageMarker = "/storage/"
        val storageIndex = encodedPath.indexOf(storageMarker)

        val relativePath = when {
            storageIndex >= 0 -> encodedPath.substring(storageIndex + storageMarker.length)
            uri.scheme.isNullOrEmpty() -> encodedPath.trimStart('/').removePrefix("storage/")
            else -> return value
        }.trimStart('/')

        if (relativePath.isBlank()) return null

        val storageRoot = BASE_URL.removeSuffix("api/").trimEnd('/') + "/storage/"
        return storageRoot + relativePath
    }

    @Volatile
    private var apiService: ApiService? = null

    fun getApiService(context: Context): ApiService {
        return apiService ?: synchronized(this) {
            apiService ?: buildRetrofit(context.applicationContext).also { apiService = it }
        }
    }

    private fun buildRetrofit(context: Context): ApiService {
        // Menggunakan PreferenceManager konsisten dengan LoginActivity & SplashActivity
        val prefManager = PreferenceManager(context)

        val authInterceptor = Interceptor { chain ->
            // Mengambil token menggunakan fungsi getToken() dari PreferenceManager
            val token = prefManager.getToken()

            val requestBuilder = chain.request().newBuilder()
                .header("Accept", "application/json")

            if (!token.isNullOrEmpty()) {
                val authHeaderValue = if (token.startsWith("Bearer ")) token else "Bearer $token"
                requestBuilder.header("Authorization", authHeaderValue)
            }

            try {
                val response = chain.proceed(requestBuilder.build())
                when {
                    response.code == 401 && !token.isNullOrEmpty() -> {
                        prefManager.clearAuthToken()
                        AppRuntimeState.setServerStatus(AppRuntimeState.ServerStatus.ONLINE)
                        AppRuntimeState.notifySessionExpired()
                    }
                    response.code >= 500 -> {
                        AppRuntimeState.setServerStatus(AppRuntimeState.ServerStatus.OFFLINE)
                    }
                    response.isSuccessful -> {
                        AppRuntimeState.setServerStatus(AppRuntimeState.ServerStatus.ONLINE)
                    }
                }
                response
            } catch (error: IOException) {
                AppRuntimeState.setServerStatus(AppRuntimeState.ServerStatus.OFFLINE)
                throw error
            }
        }

        val loggingInterceptor = HttpLoggingInterceptor().apply {
            level = if (BuildConfig.DEBUG) {
                HttpLoggingInterceptor.Level.BASIC
            } else {
                HttpLoggingInterceptor.Level.NONE
            }
        }

        val okHttpClient = OkHttpClient.Builder()
            .addInterceptor(authInterceptor)
            .addInterceptor(loggingInterceptor)
            .connectTimeout(15, TimeUnit.SECONDS)
            .readTimeout(30, TimeUnit.SECONDS)
            .writeTimeout(30, TimeUnit.SECONDS)
            .build()

        return Retrofit.Builder()
            .baseUrl(BASE_URL)
            .client(okHttpClient)
            .addConverterFactory(GsonConverterFactory.create())
            .build()
            .create(ApiService::class.java)
    }
}