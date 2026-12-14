package com.example.sakubijak

import android.os.Handler
import android.os.Looper

object AppRuntimeState {
    enum class ServerStatus {
        CHECKING,
        ONLINE,
        OFFLINE
    }

    @Volatile
    var serverStatus: ServerStatus = ServerStatus.CHECKING
        private set

    private val mainHandler = Handler(Looper.getMainLooper())
    private val statusListeners = mutableSetOf<(ServerStatus) -> Unit>()
    private val sessionListeners = mutableSetOf<() -> Unit>()

    fun setServerStatus(status: ServerStatus) {
        if (serverStatus == status) return
        serverStatus = status
        val listeners = statusListeners.toList()
        mainHandler.post {
            listeners.forEach { it(status) }
        }
    }

    fun notifySessionExpired() {
        val listeners = sessionListeners.toList()
        mainHandler.post {
            listeners.forEach { it() }
        }
    }

    fun addStatusListener(listener: (ServerStatus) -> Unit) {
        statusListeners.add(listener)
    }

    fun removeStatusListener(listener: (ServerStatus) -> Unit) {
        statusListeners.remove(listener)
    }

    fun addSessionListener(listener: () -> Unit) {
        sessionListeners.add(listener)
    }

    fun removeSessionListener(listener: () -> Unit) {
        sessionListeners.remove(listener)
    }
}
