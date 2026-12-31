package com.example

import android.app.Application
import com.example.data.PortalStore
import com.example.notifications.NotificationHelper
import com.example.util.BangladeshTime

class MubkApplication : Application() {

    lateinit var portalStore: PortalStore
        private set

    override fun onCreate() {
        super.onCreate()
        BangladeshTime.enforceProcessDefault()
        portalStore = PortalStore(applicationContext)
        NotificationHelper.ensureNotificationChannel(applicationContext)
    }
}
