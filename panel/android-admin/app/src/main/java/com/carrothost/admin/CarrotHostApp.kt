package com.carrothost.admin

import android.app.Application
import android.content.Context
import androidx.lifecycle.DefaultLifecycleObserver
import androidx.lifecycle.LifecycleOwner
import androidx.lifecycle.ProcessLifecycleOwner
import androidx.work.Constraints
import androidx.work.ExistingPeriodicWorkPolicy
import androidx.work.NetworkType
import androidx.work.PeriodicWorkRequestBuilder
import androidx.work.WorkManager
import java.util.concurrent.TimeUnit

class CarrotHostApp : Application(), DefaultLifecycleObserver {

    @Volatile
    var needsUnlock: Boolean = true

    private var wentBackgroundAt: Long = 0L

    companion object {
        private const val WORK_NAME = "carrothost_monitor_worker"

        fun scheduleFallbackWorker(context: Context) {
            val constraints = Constraints.Builder()
                .setRequiredNetworkType(NetworkType.CONNECTED)
                .build()
            val work = PeriodicWorkRequestBuilder<MonitorWorker>(15, TimeUnit.MINUTES)
                .setConstraints(constraints)
                .build()
            WorkManager.getInstance(context).enqueueUniquePeriodicWork(
                WORK_NAME,
                ExistingPeriodicWorkPolicy.KEEP,
                work,
            )
        }
    }

    override fun onCreate() {
        super<Application>.onCreate()
        NotificationHelper.ensureChannels(this)
        ProcessLifecycleOwner.get().lifecycle.addObserver(this)
        val store = SecurityStore(this)
        needsUnlock = store.isLockActive(this)
        if (store.isMonitorEnabled()) {
            scheduleFallbackWorker(this)
        }
    }

    override fun onStart(owner: LifecycleOwner) {
        val store = SecurityStore(this)
        if (!store.isLockActive(this)) {
            needsUnlock = false
            return
        }
        if (wentBackgroundAt == 0L) {
            needsUnlock = true
            return
        }
        val elapsed = System.currentTimeMillis() - wentBackgroundAt
        val thresholdMs = when (store.getLockMode()) {
            SecurityStore.LOCK_EVERY_TIME -> 0L
            SecurityStore.LOCK_1_MIN -> 60_000L
            SecurityStore.LOCK_5_MIN -> 300_000L
            else -> Long.MAX_VALUE
        }
        if (elapsed >= thresholdMs) {
            needsUnlock = true
        }
    }

    override fun onStop(owner: LifecycleOwner) {
        wentBackgroundAt = System.currentTimeMillis()
    }
}
