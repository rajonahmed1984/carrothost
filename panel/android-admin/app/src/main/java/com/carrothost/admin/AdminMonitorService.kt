package com.carrothost.admin

import android.app.PendingIntent
import android.app.Service
import android.content.Context
import android.content.Intent
import android.content.pm.ServiceInfo
import android.os.Build
import android.os.IBinder
import androidx.core.app.NotificationCompat
import java.util.concurrent.Executors
import java.util.concurrent.ScheduledExecutorService
import java.util.concurrent.TimeUnit

class AdminMonitorService : Service() {

    private var scheduler: ScheduledExecutorService? = null
    private lateinit var store: SecurityStore

    companion object {
        private const val POLL_SECONDS = 15L

        fun start(context: Context) {
            val store = SecurityStore(context)
            if (!store.isMonitorEnabled()) return
            val intent = Intent(context, AdminMonitorService::class.java)
            try {
                if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
                    context.startForegroundService(intent)
                } else {
                    context.startService(intent)
                }
            } catch (_: Throwable) {
                // Background start restrictions on certain OEMs will fall back to WorkManager.
            }
        }

        fun stop(context: Context) {
            context.stopService(Intent(context, AdminMonitorService::class.java))
        }
    }

    override fun onCreate() {
        super.onCreate()
        store = SecurityStore(this)
        NotificationHelper.ensureChannels(this)

        val openIntent = Intent(this, MainActivity::class.java)
        val pi = PendingIntent.getActivity(this, 0, openIntent, PendingIntent.FLAG_IMMUTABLE)

        val notification = NotificationCompat.Builder(this, NotificationHelper.CHANNEL_MONITOR)
            .setSmallIcon(R.drawable.ic_notifications)
            .setContentTitle("CarrotHost Live Monitor")
            .setContentText("Watching for new orders, tickets & chat")
            .setOngoing(true)
            .setSilent(true)
            .setContentIntent(pi)
            .build()

        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
            startForeground(
                NotificationHelper.MONITOR_NOTIFICATION_ID,
                notification,
                ServiceInfo.FOREGROUND_SERVICE_TYPE_DATA_SYNC,
            )
        } else {
            startForeground(NotificationHelper.MONITOR_NOTIFICATION_ID, notification)
        }

        scheduler = Executors.newSingleThreadScheduledExecutor().also { exec ->
            exec.scheduleWithFixedDelay(
                {
                    if (!store.isMonitorEnabled()) {
                        stopSelf()
                    } else {
                        SessionApiClient.checkAndNotify(this, store)
                    }
                },
                3L,
                POLL_SECONDS,
                TimeUnit.SECONDS,
            )
        }
    }

    override fun onStartCommand(intent: Intent?, flags: Int, startId: Int): Int {
        return START_STICKY
    }

    override fun onDestroy() {
        scheduler?.shutdownNow()
        scheduler = null
        super.onDestroy()
    }

    override fun onBind(intent: Intent?): IBinder? = null
}
