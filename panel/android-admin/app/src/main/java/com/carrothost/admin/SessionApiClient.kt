package com.carrothost.admin

import android.content.Context
import android.os.Build
import android.webkit.CookieManager
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.OkHttpClient
import okhttp3.Request
import okhttp3.RequestBody.Companion.toRequestBody
import org.json.JSONObject
import java.util.concurrent.TimeUnit

object SessionApiClient {

    private val jsonMedia = "application/json; charset=utf-8".toMediaType()

    private val http: OkHttpClient = OkHttpClient.Builder()
        .connectTimeout(12, TimeUnit.SECONDS)
        .readTimeout(15, TimeUnit.SECONDS)
        .writeTimeout(15, TimeUnit.SECONDS)
        .build()

    fun registerDeviceToken(store: SecurityStore): Boolean {
        val baseUrl = store.getBaseUrl()
        val cookie = CookieManager.getInstance().getCookie(baseUrl).orEmpty()
        if (cookie.isBlank()) return false

        val deviceName = "${Build.MANUFACTURER} ${Build.MODEL}".trim().ifEmpty { "Android Admin App" }
        val payload = JSONObject().put("device_name", deviceName).toString().toRequestBody(jsonMedia)

        val req = Request.Builder()
            .url("$baseUrl/api/mobile/device-token")
            .header("Accept", "application/json")
            .header("Cookie", cookie)
            .post(payload)
            .build()

        return try {
            http.newCall(req).execute().use { res ->
                if (!res.isSuccessful) return false
                val body = res.body?.string().orEmpty()
                val token = JSONObject(body).optString("token", "")
                if (token.isNotBlank()) {
                    store.setDeviceToken(token)
                    true
                } else {
                    false
                }
            }
        } catch (_: Throwable) {
            false
        }
    }

    fun resumeSession(store: SecurityStore): Boolean {
        val token = store.getDeviceToken() ?: return false
        val baseUrl = store.getBaseUrl()
        val req = Request.Builder()
            .url("$baseUrl/api/mobile/session")
            .header("Accept", "application/json")
            .header("Authorization", "Bearer $token")
            .post("{}".toRequestBody(jsonMedia))
            .build()

        return try {
            http.newCall(req).execute().use { res ->
                if (res.code == 401 || res.code == 403) {
                    store.setDeviceToken(null)
                    return false
                }
                if (!res.isSuccessful) return false

                val cm = CookieManager.getInstance()
                res.headers("Set-Cookie").forEach { setCookie ->
                    cm.setCookie(baseUrl, setCookie)
                }
                cm.flush()
                true
            }
        } catch (_: Throwable) {
            false
        }
    }

    fun revokeDeviceToken(store: SecurityStore) {
        val token = store.getDeviceToken() ?: return
        val baseUrl = store.getBaseUrl()
        val req = Request.Builder()
            .url("$baseUrl/api/mobile/device-token")
            .header("Accept", "application/json")
            .header("Authorization", "Bearer $token")
            .delete()
            .build()

        try {
            http.newCall(req).execute().close()
        } catch (_: Throwable) {
            // Best-effort server revocation; local token is cleared regardless.
        } finally {
            store.setDeviceToken(null)
        }
    }

    /**
     * Polls /api/mobile/notifications (using Bearer token or WebView cookie), falling back to
     * /api/badges + /api/dashboard if the live server hasn't deployed /api/mobile/notifications yet.
     */
    fun checkAndNotify(context: Context, store: SecurityStore) {
        if (!store.isMonitorEnabled()) return

        val baseUrl = store.getBaseUrl()
        val token = store.getDeviceToken()
        val cookie = CookieManager.getInstance().getCookie(baseUrl).orEmpty()
        if (token.isNullOrBlank() && cookie.isBlank()) return

        if (tryMobileNotifications(context, store, baseUrl, token, cookie)) {
            return
        }

        // Fallback for servers that only have /api/badges and /api/dashboard.
        tryFallbackBadgesAndDashboard(context, store, baseUrl, cookie, token)
    }

    private fun tryMobileNotifications(
        context: Context,
        store: SecurityStore,
        baseUrl: String,
        token: String?,
        cookie: String,
    ): Boolean {
        val reqBuilder = Request.Builder()
            .url("$baseUrl/api/mobile/notifications")
            .header("Accept", "application/json")
            .header("X-Background", "1")
        if (!token.isNullOrBlank()) {
            reqBuilder.header("Authorization", "Bearer $token")
        }
        if (cookie.isNotBlank()) {
            reqBuilder.header("Cookie", cookie)
        }

        return try {
            http.newCall(reqBuilder.build()).execute().use { res ->
                if (res.code == 404) return false
                if (!res.isSuccessful) return true // Stop without falling back on transient 5xx/401

                val json = JSONObject(res.body?.string().orEmpty())
                val counts = json.optJSONObject("counts") ?: return true
                val latest = json.optJSONObject("latest")

                val pendingOrders = counts.optInt("pending_orders", 0)
                val awaitingTickets = counts.optInt("awaiting_tickets", 0)
                val unreadChat = counts.optInt("unread_chat", 0)

                val orderObj = latest?.optJSONObject("order")
                val ticketObj = latest?.optJSONObject("ticket")
                val chatObj = latest?.optJSONObject("chat")

                val latestOrderId = orderObj?.optLong("id", -1L) ?: -1L
                val latestTicketId = ticketObj?.optLong("id", -1L) ?: -1L
                val latestChatId = chatObj?.optLong("id", -1L) ?: -1L

                evaluateOrder(context, store, pendingOrders, latestOrderId, orderObj)
                evaluateTicket(context, store, awaitingTickets, latestTicketId, ticketObj)
                evaluateChat(context, store, unreadChat, latestChatId, chatObj)
                true
            }
        } catch (_: Throwable) {
            true
        }
    }

    private fun tryFallbackBadgesAndDashboard(
        context: Context,
        store: SecurityStore,
        baseUrl: String,
        cookie: String,
        token: String?,
    ) {
        var activeCookie = cookie
        if (activeCookie.isBlank() && !token.isNullOrBlank()) {
            if (resumeSession(store)) {
                activeCookie = CookieManager.getInstance().getCookie(baseUrl).orEmpty()
            }
        }
        if (activeCookie.isBlank()) return

        try {
            val badgesReq = Request.Builder()
                .url("$baseUrl/api/badges")
                .header("Accept", "application/json")
                .header("Cookie", activeCookie)
                .header("X-Background", "1")
                .build()

            http.newCall(badgesReq).execute().use { res ->
                if (res.isSuccessful) {
                    val b = JSONObject(res.body?.string().orEmpty())
                    val awaitingTickets = b.optInt("awaiting_tickets", 0)
                    val unreadChat = b.optInt("unread_chat", 0)
                    evaluateTicket(context, store, awaitingTickets, -1L, null)
                    evaluateChat(context, store, unreadChat, -1L, null)
                }
            }

            val dashReq = Request.Builder()
                .url("$baseUrl/api/dashboard")
                .header("Accept", "application/json")
                .header("Cookie", activeCookie)
                .header("X-Background", "1")
                .build()

            http.newCall(dashReq).execute().use { res ->
                if (res.isSuccessful) {
                    val d = JSONObject(res.body?.string().orEmpty())
                    val pendingOrders = d.optInt("pending_orders", 0)
                    evaluateOrder(context, store, pendingOrders, -1L, null)
                }
            }
        } catch (_: Throwable) {
            // Network unavailable; retry on next poll tick.
        }
    }

    private fun evaluateOrder(context: Context, store: SecurityStore, count: Int, latestId: Long, obj: JSONObject?) {
        val prevCount = store.getLastOrderCount()
        val prevId = store.getLastOrderId()
        if (prevCount == -1) {
            store.saveOrderBaseline(count, latestId)
            return
        }

        val isNew = (latestId > 0 && latestId != prevId) || count > prevCount
        if (isNew && count > 0 && store.isNotifyOrders()) {
            val orderNo = obj?.optString("order_number", "").orEmpty()
            val client = obj?.optString("client_name", "Customer").orEmpty()
            val amount = obj?.optString("amount", "").orEmpty()
            val currency = obj?.optString("currency", "BDT").orEmpty()
            val title = if (orderNo.isNotBlank()) "New Order #$orderNo" else "New Pending Order"
            val body = if (amount.isNotBlank()) "$client placed an order ($currency $amount)" else "$count pending order(s) awaiting acceptance."
            val target = if (latestId > 0) "/admin/orders/$latestId" else "/admin/pending-orders"
            NotificationHelper.notifyOrder(context, title, body, target)
        }
        store.saveOrderBaseline(count, latestId)
    }

    private fun evaluateTicket(context: Context, store: SecurityStore, count: Int, latestId: Long, obj: JSONObject?) {
        val prevCount = store.getLastTicketCount()
        val prevId = store.getLastTicketId()
        if (prevCount == -1) {
            store.saveTicketBaseline(count, latestId)
            return
        }

        val isNew = (latestId > 0 && latestId != prevId) || count > prevCount
        if (isNew && count > 0 && store.isNotifyTickets()) {
            val subject = obj?.optString("subject", "").orEmpty()
            val client = obj?.optString("client_name", "Customer").orEmpty()
            val title = if (subject.isNotBlank()) "Ticket: $subject" else "Support Ticket Alert"
            val body = if (subject.isNotBlank()) "Update from $client ($count awaiting reply)" else "$count support ticket(s) awaiting reply."
            val target = if (latestId > 0) "/admin/tickets/$latestId" else "/admin/tickets"
            NotificationHelper.notifyTicket(context, title, body, target)
        }
        store.saveTicketBaseline(count, latestId)
    }

    private fun evaluateChat(context: Context, store: SecurityStore, count: Int, latestId: Long, obj: JSONObject?) {
        val prevCount = store.getLastChatCount()
        val prevId = store.getLastChatId()
        if (prevCount == -1) {
            store.saveChatBaseline(count, latestId)
            return
        }

        val isNew = (latestId > 0 && latestId != prevId) || count > prevCount
        if (isNew && count > 0 && store.isNotifyChat()) {
            val client = obj?.optString("client_name", "Customer").orEmpty()
            val msg = obj?.optString("message", "").orEmpty()
            val clientId = obj?.optLong("client_id", -1L) ?: -1L
            val title = if (client.isNotBlank() && obj != null) "Live Chat · $client" else "New Live Chat Message"
            val body = msg.ifBlank { "$count unread customer chat message(s)." }
            val target = if (clientId > 0) "/admin/chats/$clientId" else "/admin/chats"
            NotificationHelper.notifyChat(context, title, body, target)
        }
        store.saveChatBaseline(count, latestId)
    }
}
