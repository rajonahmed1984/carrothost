package com.carrothost.admin

import android.content.Context
import android.content.SharedPreferences
import android.util.Base64
import androidx.biometric.BiometricManager
import androidx.security.crypto.EncryptedSharedPreferences
import androidx.security.crypto.MasterKey
import java.security.MessageDigest
import java.security.SecureRandom
import javax.crypto.SecretKeyFactory
import javax.crypto.spec.PBEKeySpec

class SecurityStore(context: Context) {

    private val prefs: SharedPreferences = createEncryptedPrefs(context.applicationContext)

    companion object {
        const val DEFAULT_BASE_URL = "https://my.carrothost.com"
        const val LOCK_EVERY_TIME = "every_time"
        const val LOCK_1_MIN = "1m"
        const val LOCK_5_MIN = "5m"
        const val LOCK_OFF = "off"

        private const val KEY_PIN_HASH = "pin_hash"
        private const val KEY_PIN_SALT = "pin_salt"
        private const val KEY_PIN_LENGTH = "pin_length"
        private const val KEY_BIOMETRIC = "biometric_enabled"
        private const val KEY_LOCK_MODE = "lock_mode"
        private const val KEY_FLAG_SECURE = "flag_secure"
        private const val KEY_LOCK_PROMPTED = "lock_setup_prompted"
        private const val KEY_PIN_FAILED_COUNT = "pin_failed_count"
        private const val KEY_PIN_LOCKED_UNTIL = "pin_locked_until"

        private const val KEY_DEVICE_TOKEN = "device_token"
        private const val KEY_BASE_URL = "base_url"
        private const val KEY_EXPLICIT_LOGOUT = "explicit_logout"

        private const val KEY_MONITOR_ENABLED = "monitor_enabled"
        private const val KEY_NOTIFY_ORDERS = "notify_orders"
        private const val KEY_NOTIFY_TICKETS = "notify_tickets"
        private const val KEY_NOTIFY_CHAT = "notify_chat"

        private const val KEY_LAST_ORDER_COUNT = "last_order_count"
        private const val KEY_LAST_ORDER_ID = "last_order_id"
        private const val KEY_LAST_TICKET_COUNT = "last_ticket_count"
        private const val KEY_LAST_TICKET_ID = "last_ticket_id"
        private const val KEY_LAST_CHAT_COUNT = "last_chat_count"
        private const val KEY_LAST_CHAT_ID = "last_chat_id"

        private fun createEncryptedPrefs(appContext: Context): SharedPreferences {
            return try {
                val masterKey = MasterKey.Builder(appContext)
                    .setKeyScheme(MasterKey.KeyScheme.AES256_GCM)
                    .build()
                EncryptedSharedPreferences.create(
                    appContext,
                    "carrothost_admin_secure",
                    masterKey,
                    EncryptedSharedPreferences.PrefKeyEncryptionScheme.AES256_SIV,
                    EncryptedSharedPreferences.PrefValueEncryptionScheme.AES256_GCM,
                )
            } catch (_: Throwable) {
                appContext.getSharedPreferences("carrothost_admin_fallback", Context.MODE_PRIVATE)
            }
        }
    }

    fun getBaseUrl(): String {
        val raw = prefs.getString(KEY_BASE_URL, DEFAULT_BASE_URL)?.trim().orEmpty()
        val normalized = if (raw.startsWith("https://")) raw.trimEnd('/') else DEFAULT_BASE_URL
        return normalized.ifEmpty { DEFAULT_BASE_URL }
    }

    fun setBaseUrl(url: String) {
        val clean = url.trim().trimEnd('/')
        if (clean.startsWith("https://")) {
            prefs.edit().putString(KEY_BASE_URL, clean).apply()
        }
    }

    fun hasPin(): Boolean = !prefs.getString(KEY_PIN_HASH, null).isNullOrEmpty()

    fun getPinLength(): Int = prefs.getInt(KEY_PIN_LENGTH, 4).coerceIn(4, 6)

    fun setPin(pin: String) {
        val salt = ByteArray(16).also { SecureRandom().nextBytes(it) }
        val hash = pbkdf2(pin, salt)
        prefs.edit()
            .putString(KEY_PIN_SALT, Base64.encodeToString(salt, Base64.NO_WRAP))
            .putString(KEY_PIN_HASH, Base64.encodeToString(hash, Base64.NO_WRAP))
            .putInt(KEY_PIN_LENGTH, pin.length)
            .putInt(KEY_PIN_FAILED_COUNT, 0)
            .putLong(KEY_PIN_LOCKED_UNTIL, 0L)
            .apply()
    }

    fun clearPin() {
        prefs.edit()
            .remove(KEY_PIN_SALT)
            .remove(KEY_PIN_HASH)
            .remove(KEY_PIN_LENGTH)
            .putInt(KEY_PIN_FAILED_COUNT, 0)
            .putLong(KEY_PIN_LOCKED_UNTIL, 0L)
            .apply()
    }

    fun verifyPin(candidate: String): Boolean {
        val saltB64 = prefs.getString(KEY_PIN_SALT, null) ?: return false
        val hashB64 = prefs.getString(KEY_PIN_HASH, null) ?: return false
        val salt = Base64.decode(saltB64, Base64.NO_WRAP)
        val expected = Base64.decode(hashB64, Base64.NO_WRAP)
        val actual = pbkdf2(candidate, salt)
        val ok = MessageDigest.isEqual(expected, actual)
        if (ok) {
            prefs.edit().putInt(KEY_PIN_FAILED_COUNT, 0).putLong(KEY_PIN_LOCKED_UNTIL, 0L).apply()
        } else {
            val fails = prefs.getInt(KEY_PIN_FAILED_COUNT, 0) + 1
            val lockedUntil = if (fails >= 5) System.currentTimeMillis() + 30_000L else 0L
            prefs.edit().putInt(KEY_PIN_FAILED_COUNT, fails).putLong(KEY_PIN_LOCKED_UNTIL, lockedUntil).apply()
        }
        return ok
    }

    fun getPinLockoutRemainingSeconds(): Long {
        val until = prefs.getLong(KEY_PIN_LOCKED_UNTIL, 0L)
        val rem = (until - System.currentTimeMillis()) / 1000L
        return if (rem > 0) rem else 0L
    }

    fun isBiometricEnabled(): Boolean = prefs.getBoolean(KEY_BIOMETRIC, true)

    fun setBiometricEnabled(enabled: Boolean) {
        prefs.edit().putBoolean(KEY_BIOMETRIC, enabled).apply()
    }

    fun canUseBiometric(context: Context): Boolean {
        val bm = BiometricManager.from(context)
        val res = bm.canAuthenticate(BiometricManager.Authenticators.BIOMETRIC_STRONG or BiometricManager.Authenticators.BIOMETRIC_WEAK)
        return res == BiometricManager.BIOMETRIC_SUCCESS
    }

    fun isLockActive(context: Context): Boolean {
        if (getLockMode() == LOCK_OFF) return false
        return hasPin() || (isBiometricEnabled() && canUseBiometric(context))
    }

    fun getLockMode(): String = prefs.getString(KEY_LOCK_MODE, LOCK_EVERY_TIME) ?: LOCK_EVERY_TIME

    fun setLockMode(mode: String) {
        prefs.edit().putString(KEY_LOCK_MODE, mode).apply()
    }

    fun isFlagSecureEnabled(): Boolean = prefs.getBoolean(KEY_FLAG_SECURE, true)

    fun setFlagSecureEnabled(enabled: Boolean) {
        prefs.edit().putBoolean(KEY_FLAG_SECURE, enabled).apply()
    }

    fun wasLockSetupPrompted(): Boolean = prefs.getBoolean(KEY_LOCK_PROMPTED, false)

    fun setLockSetupPrompted(prompted: Boolean) {
        prefs.edit().putBoolean(KEY_LOCK_PROMPTED, prompted).apply()
    }

    fun getDeviceToken(): String? = prefs.getString(KEY_DEVICE_TOKEN, null)

    fun setDeviceToken(token: String?) {
        if (token.isNullOrBlank()) {
            prefs.edit().remove(KEY_DEVICE_TOKEN).apply()
        } else {
            prefs.edit().putString(KEY_DEVICE_TOKEN, token).putBoolean(KEY_EXPLICIT_LOGOUT, false).apply()
        }
    }

    fun isExplicitLogout(): Boolean = prefs.getBoolean(KEY_EXPLICIT_LOGOUT, false)

    fun setExplicitLogout(logout: Boolean) {
        prefs.edit().putBoolean(KEY_EXPLICIT_LOGOUT, logout).apply()
    }

    fun isMonitorEnabled(): Boolean = prefs.getBoolean(KEY_MONITOR_ENABLED, true)

    fun setMonitorEnabled(enabled: Boolean) {
        prefs.edit().putBoolean(KEY_MONITOR_ENABLED, enabled).apply()
    }

    fun isNotifyOrders(): Boolean = prefs.getBoolean(KEY_NOTIFY_ORDERS, true)

    fun setNotifyOrders(enabled: Boolean) {
        prefs.edit().putBoolean(KEY_NOTIFY_ORDERS, enabled).apply()
    }

    fun isNotifyTickets(): Boolean = prefs.getBoolean(KEY_NOTIFY_TICKETS, true)

    fun setNotifyTickets(enabled: Boolean) {
        prefs.edit().putBoolean(KEY_NOTIFY_TICKETS, enabled).apply()
    }

    fun isNotifyChat(): Boolean = prefs.getBoolean(KEY_NOTIFY_CHAT, true)

    fun setNotifyChat(enabled: Boolean) {
        prefs.edit().putBoolean(KEY_NOTIFY_CHAT, enabled).apply()
    }

    fun getLastOrderCount(): Int = prefs.getInt(KEY_LAST_ORDER_COUNT, -1)
    fun getLastOrderId(): Long = prefs.getLong(KEY_LAST_ORDER_ID, -1L)
    fun saveOrderBaseline(count: Int, latestId: Long) {
        prefs.edit().putInt(KEY_LAST_ORDER_COUNT, count).putLong(KEY_LAST_ORDER_ID, latestId).apply()
    }

    fun getLastTicketCount(): Int = prefs.getInt(KEY_LAST_TICKET_COUNT, -1)
    fun getLastTicketId(): Long = prefs.getLong(KEY_LAST_TICKET_ID, -1L)
    fun saveTicketBaseline(count: Int, latestId: Long) {
        prefs.edit().putInt(KEY_LAST_TICKET_COUNT, count).putLong(KEY_LAST_TICKET_ID, latestId).apply()
    }

    fun getLastChatCount(): Int = prefs.getInt(KEY_LAST_CHAT_COUNT, -1)
    fun getLastChatId(): Long = prefs.getLong(KEY_LAST_CHAT_ID, -1L)
    fun saveChatBaseline(count: Int, latestId: Long) {
        prefs.edit().putInt(KEY_LAST_CHAT_COUNT, count).putLong(KEY_LAST_CHAT_ID, latestId).apply()
    }

    fun resetNotificationBaselines() {
        prefs.edit()
            .remove(KEY_LAST_ORDER_COUNT).remove(KEY_LAST_ORDER_ID)
            .remove(KEY_LAST_TICKET_COUNT).remove(KEY_LAST_TICKET_ID)
            .remove(KEY_LAST_CHAT_COUNT).remove(KEY_LAST_CHAT_ID)
            .apply()
    }

    private fun pbkdf2(pin: String, salt: ByteArray): ByteArray {
        val spec = PBEKeySpec(pin.toCharArray(), salt, 10_000, 256)
        return SecretKeyFactory.getInstance("PBKDF2WithHmacSHA256").generateSecret(spec).encoded
    }
}
