package com.example.sakubijak

import android.app.Application
import android.content.Context
import android.content.Intent
import android.net.ConnectivityManager
import android.net.Network
import android.net.NetworkCapabilities
import android.net.NetworkRequest


class MySubApplication : Application(){
    private lateinit var networkCallback: ConnectivityManager.NetworkCallback

    override fun onCreate(){
        super.onCreate()
        val themePref = ThemePreferences(this)
        themePref.applyTheme(themePref.isDarkMode())

        registerNetworkCallback()

        AppRuntimeState.addSessionListener {
            PreferenceManager(this).clearSession()
            val intent = Intent(this, LoginActivity::class.java).apply {
                flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TASK
                putExtra(LoginActivity.EXTRA_SESSION_EXPIRED, true)
            }
            startActivity(intent)
        }
    }

    private fun registerNetworkCallback() {
        val connectivityManager =
            getSystemService(Context.CONNECTIVITY_SERVICE) as ConnectivityManager
        val request = NetworkRequest.Builder()
            .addCapability(NetworkCapabilities.NET_CAPABILITY_INTERNET)
            .build()

        networkCallback = object : ConnectivityManager.NetworkCallback() {
            override fun onAvailable(network: Network) {
                AppRuntimeState.setServerStatus(AppRuntimeState.ServerStatus.CHECKING)
            }

            override fun onLost(network: Network) {
                AppRuntimeState.setServerStatus(AppRuntimeState.ServerStatus.OFFLINE)
            }
        }

        val activeNetwork = connectivityManager.activeNetwork
        val isConnected = activeNetwork != null &&
            connectivityManager.getNetworkCapabilities(activeNetwork)
                ?.hasCapability(NetworkCapabilities.NET_CAPABILITY_INTERNET) == true
        AppRuntimeState.setServerStatus(
            if (isConnected) AppRuntimeState.ServerStatus.CHECKING
            else AppRuntimeState.ServerStatus.OFFLINE
        )

        connectivityManager.registerNetworkCallback(request, networkCallback)
    }
}