package com.carrothost.admin

import android.content.Context
import androidx.work.Worker
import androidx.work.WorkerParameters

class MonitorWorker(appContext: Context, params: WorkerParameters) : Worker(appContext, params) {
    override fun doWork(): Result {
        val store = SecurityStore(applicationContext)
        if (!store.isMonitorEnabled()) {
            return Result.success()
        }
        SessionApiClient.checkAndNotify(applicationContext, store)
        return Result.success()
    }
}
