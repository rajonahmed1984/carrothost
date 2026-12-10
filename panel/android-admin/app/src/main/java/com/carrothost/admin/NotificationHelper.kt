package com.carrothost.admin

import android.Manifest
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.os.Build
import androidx.core.app.NotificationCompat
import androidx.core.app.NotificationManagerCompat
import androidx.core.content.ContextCompat

object NotificationHelper {

    const val CHANNEL_MONITOR = "carrothost_monitor"
    const val CHANNEL_ORDERS = "carrothost_orders"
    const val CHANNEL_TICKETS = "carrothost_tickets"
    const val CHANNEL_CHAT = "carrothost_chat"

    const val EXTRA_TARGET_PATH = "extra_target_path"
    const val MONITOR_NOTIFICATION_ID = 1001

    fun ensureChannels(context: Context) {
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.O) return
        val nm = context.getSystemService(Context.NOTIFICATION_SERVICE) as NotificationManager

        val monitor = NotificationChannel(
            CHANNEL_MONITOR,
            "Live Monitor Status",
            NotificationManager.IMPORTANCE_LOW,
        ).apply {
            description = "Keeps live order, ticket and chat notifications active in background."
            setShowBadge(false)
        }

        val orders = NotificationChannel(
            CHANNEL_ORDERS,
            "New Orders",
            NotificationManager.IMPORTANCE_HIGH,
        ).apply {
            description = "Alerts when a new customer order arrives."
            enableVibration(true)
        }

        val tickets = NotificationChannel(
            CHANNEL_TICKETS,
            "Support Tickets",
            NotificationManager.IMPORTANCE_HIGH,
        ).apply {
            description = "Alerts when a new ticket or customer reply arrives."
            enableVibration(true)
        }

        val chat = NotificationChannel(
            CHANNEL_CHAT,
            "Live Chat",
            NotificationManager.IMPORTANCE_HIGH,
        ).apply {
            description = "Alerts when a customer sends a live chat message."
            enableVibration(true)
        }

        nm.createNotificationChannels(listOf(monitor, orders, tickets, chat))
    }

    fun hasPostPermission(context: Context): Boolean {
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.TIRAMISU) return true
        return ContextCompat.checkSelfPermission(context, Manifest.permission.POST_NOTIFICATIONS) == PackageManager.PERMISSION_GRANTED
    }

    fun notifyOrder(context: Context, title: String, body: String, targetPath: String = "/admin/pending-orders") {
        postAlert(context, CHANNEL_ORDERS, 2000 + (System.currentTimeMillis() % 1000).toInt(), title, body, targetPath)
    }

    fun notifyTicket(context: Context, title: String, body: String, targetPath: String = "/admin/tickets") {
        postAlert(context, CHANNEL_TICKETS, 3000 + (System.currentTimeMillis() % 1000).toInt(), title, body, targetPath)
    }

    fun notifyChat(context: Context, title: String, body: String, targetPath: String = "/admin/chats") {
        postAlert(context, CHANNEL_CHAT, 4000 + (System.currentTimeMillis() % 1000).toInt(), title, body, targetPath)
    }

    private fun postAlert(
        context: Context,
        channelId: String,
        notificationId: Int,
        title: String,
        body: String,
        targetPath: String,
    ) {
        if (!hasPostPermission(context)) return
        ensureChannels(context)

        val intent = Intent(context, MainActivity::class.java).apply {
            flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_SINGLE_TOP or Intent.FLAG_ACTIVITY_CLEAR_TOP
            putExtra(EXTRA_TARGET_PATH, targetPath)
        }
        val pi = PendingIntent.getActivity(
            context,
            notificationId,
            intent,
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE,
        )

        val notif = NotificationCompat.Builder(context, channelId)
            .setSmallIcon(R.drawable.ic_notifications)
            .setContentTitle(title)
            .setContentText(body)
            .setStyle(NotificationCompat.BigTextStyle().bigText(body))
            .setPriority(NotificationCompat.PRIORITY_HIGH)
            .setAutoCancel(true)
            .setContentIntent(pi)
            .build()

        try {
            NotificationManagerCompat.from(context).notify(notificationId, notif)
        } catch (_: SecurityException) {
            // Permission revoked mid-flight.
        }
    }
}
