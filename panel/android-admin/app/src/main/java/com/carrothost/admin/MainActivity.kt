package com.carrothost.admin

import android.Manifest
import android.annotation.SuppressLint
import android.app.DownloadManager
import android.content.Intent
import android.content.pm.PackageManager
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.os.Environment
import android.view.View
import android.view.WindowManager
import android.webkit.CookieManager
import android.webkit.URLUtil
import android.webkit.ValueCallback
import android.webkit.WebChromeClient
import android.webkit.WebResourceError
import android.webkit.WebResourceRequest
import android.webkit.WebSettings
import android.webkit.WebView
import android.webkit.WebViewClient
import android.widget.Toast
import androidx.activity.OnBackPressedCallback
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AppCompatActivity
import androidx.biometric.BiometricPrompt
import androidx.browser.customtabs.CustomTabsIntent
import androidx.core.content.ContextCompat
import com.carrothost.admin.databinding.ActivityMainBinding
import com.google.android.material.dialog.MaterialAlertDialogBuilder
import java.util.concurrent.Executors

class MainActivity : AppCompatActivity() {

    private lateinit var binding: ActivityMainBinding
    private lateinit var store: SecurityStore
    private val ioExecutor = Executors.newSingleThreadExecutor()

    private var fileUploadCallback: ValueCallback<Array<Uri>>? = null
    private var pendingTargetPath: String? = null
    private var enteredPin = StringBuilder()
    private var resumingSession = false
    private var initialLoaded = false
    private var biometricShowing = false

    private val fileChooserLauncher = registerForActivityResult(ActivityResultContracts.StartActivityForResult()) { result ->
        val uris: Array<Uri>? = if (result.resultCode == RESULT_OK) {
            WebChromeClient.FileChooserParams.parseResult(result.resultCode, result.data)
        } else {
            null
        }
        fileUploadCallback?.onReceiveValue(uris)
        fileUploadCallback = null
    }

    private val notifPermissionLauncher = registerForActivityResult(ActivityResultContracts.RequestPermission()) { granted ->
        if (granted && store.isMonitorEnabled()) {
            AdminMonitorService.start(this)
        }
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        store = SecurityStore(this)
        applyScreenSecurityFlag()

        binding = ActivityMainBinding.inflate(layoutInflater)
        setContentView(binding.root)

        pendingTargetPath = intent.getStringExtra(NotificationHelper.EXTRA_TARGET_PATH)

        setupToolbar()
        setupLockPad()
        setupWebView()
        setupBackNavigation()
        requestNotificationPermissionIfNeeded()

        if (store.isMonitorEnabled()) {
            AdminMonitorService.start(this)
            CarrotHostApp.scheduleFallbackWorker(this)
        }
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        setIntent(intent)
        val path = intent.getStringExtra(NotificationHelper.EXTRA_TARGET_PATH)
        if (!path.isNullOrBlank()) {
            pendingTargetPath = path
            if (binding.lockOverlay.visibility != View.VISIBLE) {
                loadPath(path)
                pendingTargetPath = null
            }
        }
    }

    override fun onResume() {
        super.onResume()
        applyScreenSecurityFlag()
        val app = application as CarrotHostApp

        if (store.isLockActive(this) && app.needsUnlock) {
            showLockOverlay()
        } else {
            hideLockOverlay()
            ensureInitialLoad()
        }
    }

    override fun onPause() {
        CookieManager.getInstance().flush()
        super.onPause()
    }

    override fun onDestroy() {
        ioExecutor.shutdownNow()
        super.onDestroy()
    }

    private fun applyScreenSecurityFlag() {
        if (store.isFlagSecureEnabled()) {
            window.setFlags(WindowManager.LayoutParams.FLAG_SECURE, WindowManager.LayoutParams.FLAG_SECURE)
        } else {
            window.clearFlags(WindowManager.LayoutParams.FLAG_SECURE)
        }
    }

    private fun setupToolbar() {
        binding.btnQuickLock.setOnClickListener {
            if (store.isLockActive(this)) {
                (application as CarrotHostApp).needsUnlock = true
                showLockOverlay()
            } else {
                Toast.makeText(this, "Set a PIN or Fingerprint in Settings first.", Toast.LENGTH_SHORT).show()
                startActivity(Intent(this, SettingsActivity::class.java))
            }
        }

        binding.btnRefresh.setOnClickListener {
            binding.offlineOverlay.visibility = View.GONE
            binding.webView.reload()
        }

        binding.btnSettings.setOnClickListener {
            startActivity(Intent(this, SettingsActivity::class.java))
        }

        binding.btnRetryLoad.setOnClickListener {
            binding.offlineOverlay.visibility = View.GONE
            binding.webView.reload()
        }
    }

    @SuppressLint("SetJavaScriptEnabled")
    private fun setupWebView() {
        val cm = CookieManager.getInstance()
        cm.setAcceptCookie(true)
        cm.setAcceptThirdPartyCookies(binding.webView, true)

        binding.webView.settings.apply {
            javaScriptEnabled = true
            domStorageEnabled = true
            databaseEnabled = true
            mixedContentMode = WebSettings.MIXED_CONTENT_NEVER_ALLOW
            allowFileAccess = false
            allowContentAccess = true
            useWideViewPort = true
            loadWithOverviewMode = true
            userAgentString = "$userAgentString CarrotHostAdminApp/1.0"
        }

        binding.swipeRefresh.setOnChildScrollUpCallback { _, _ -> binding.webView.scrollY > 0 }
        binding.swipeRefresh.setColorSchemeResources(R.color.brand_orange)
        binding.swipeRefresh.setOnRefreshListener {
            binding.webView.reload()
        }

        binding.webView.webChromeClient = object : WebChromeClient() {
            override fun onProgressChanged(view: WebView?, newProgress: Int) {
                if (newProgress in 1..99) {
                    binding.webProgress.visibility = View.VISIBLE
                    binding.webProgress.progress = newProgress
                } else {
                    binding.webProgress.visibility = View.GONE
                    binding.swipeRefresh.isRefreshing = false
                }
            }

            override fun onShowFileChooser(
                webView: WebView?,
                filePathCallback: ValueCallback<Array<Uri>>?,
                fileChooserParams: FileChooserParams?,
            ): Boolean {
                fileUploadCallback?.onReceiveValue(null)
                fileUploadCallback = filePathCallback
                return try {
                    val intent = fileChooserParams?.createIntent() ?: Intent(Intent.ACTION_GET_CONTENT).apply {
                        addCategory(Intent.CATEGORY_OPENABLE)
                        type = "*/*"
                    }
                    fileChooserLauncher.launch(intent)
                    true
                } catch (_: Throwable) {
                    fileUploadCallback = null
                    false
                }
            }
        }

        binding.webView.setDownloadListener { url, userAgent, contentDisposition, mimeType, _ ->
            try {
                val request = DownloadManager.Request(Uri.parse(url)).apply {
                    setMimeType(mimeType)
                    val cookie = CookieManager.getInstance().getCookie(url)
                    if (!cookie.isNullOrBlank()) addRequestHeader("Cookie", cookie)
                    addRequestHeader("User-Agent", userAgent)
                    val fileName = URLUtil.guessFileName(url, contentDisposition, mimeType)
                    setTitle(fileName)
                    setDescription("Downloading from CarrotHost Admin...")
                    setNotificationVisibility(DownloadManager.Request.VISIBILITY_VISIBLE_NOTIFY_COMPLETED)
                    setDestinationInExternalPublicDir(Environment.DIRECTORY_DOWNLOADS, fileName)
                }
                val dm = getSystemService(DOWNLOAD_SERVICE) as DownloadManager
                dm.enqueue(request)
                Toast.makeText(this, "Downloading file...", Toast.LENGTH_SHORT).show()
            } catch (_: Throwable) {
                Toast.makeText(this, "Could not start download.", Toast.LENGTH_SHORT).show()
            }
        }

        binding.webView.webViewClient = object : WebViewClient() {
            override fun shouldOverrideUrlLoading(view: WebView?, request: WebResourceRequest?): Boolean {
                val uri = request?.url ?: return false
                val targetHost = uri.host?.lowercase().orEmpty()
                val panelHost = Uri.parse(store.getBaseUrl()).host?.lowercase().orEmpty()

                if (uri.scheme in listOf("http", "https") && targetHost == panelHost) {
                    return false
                }

                return try {
                    if (uri.scheme in listOf("http", "https")) {
                        CustomTabsIntent.Builder().build().launchUrl(this@MainActivity, uri)
                    } else {
                        startActivity(Intent(Intent.ACTION_VIEW, uri))
                    }
                    true
                } catch (_: Throwable) {
                    false
                }
            }

            override fun onPageFinished(view: WebView?, url: String?) {
                super.onPageFinished(view, url)
                binding.swipeRefresh.isRefreshing = false
                binding.webProgress.visibility = View.GONE
                CookieManager.getInstance().flush()

                val pageTitle = view?.title?.substringBefore(" | ")?.trim().orEmpty()
                if (pageTitle.isNotBlank() && !pageTitle.startsWith("http")) {
                    binding.topBarTitle.text = pageTitle
                }

                if (url.isNullOrBlank()) return
                handlePageAuthenticatedState(url)
            }

            override fun onReceivedError(view: WebView?, request: WebResourceRequest?, error: WebResourceError?) {
                super.onReceivedError(view, request, error)
                if (request?.isForMainFrame == true) {
                    binding.swipeRefresh.isRefreshing = false
                    binding.offlineOverlay.visibility = View.VISIBLE
                }
            }
        }
    }

    private fun handlePageAuthenticatedState(url: String) {
        val path = Uri.parse(url).path.orEmpty()
        val isAuthPage = path.startsWith("/admin/login") ||
            path.startsWith("/admin/forgot-password") ||
            path.startsWith("/admin/reset-password")

        if (isAuthPage) {
            if (path.startsWith("/admin/login") && !store.isExplicitLogout() && store.getDeviceToken() != null && !resumingSession) {
                resumingSession = true
                ioExecutor.execute {
                    val ok = SessionApiClient.resumeSession(store)
                    runOnUiThread {
                        resumingSession = false
                        if (ok) {
                            loadPath(pendingTargetPath ?: "/admin")
                            pendingTargetPath = null
                        }
                    }
                }
            }
            return
        }

        if (path.startsWith("/admin")) {
            store.setExplicitLogout(false)

            if (store.getDeviceToken() == null) {
                ioExecutor.execute {
                    SessionApiClient.registerDeviceToken(store)
                }
            }

            if (store.isMonitorEnabled()) {
                AdminMonitorService.start(this)
            }

            if (!store.hasPin() && !store.wasLockSetupPrompted()) {
                store.setLockSetupPrompted(true)
                showLockSetupPrompt()
            }
        }
    }

    private fun showLockSetupPrompt() {
        MaterialAlertDialogBuilder(this)
            .setTitle("Enable App Security Lock")
            .setMessage("Protect your admin panel with a PIN or Fingerprint lock on every browsing session.")
            .setPositiveButton("Configure Lock") { _, _ ->
                startActivity(Intent(this, SettingsActivity::class.java))
            }
            .setNegativeButton("Later", null)
            .show()
    }

    private fun ensureInitialLoad() {
        if (initialLoaded) {
            pendingTargetPath?.let {
                loadPath(it)
                pendingTargetPath = null
            }
            return
        }
        initialLoaded = true

        val target = pendingTargetPath ?: "/admin/login?redirect=%2Fadmin"
        pendingTargetPath = null

        val hasToken = store.getDeviceToken() != null && !store.isExplicitLogout()
        if (hasToken) {
            resumingSession = true
            ioExecutor.execute {
                val resumed = SessionApiClient.resumeSession(store)
                runOnUiThread {
                    resumingSession = false
                    loadPath(if (resumed) "/admin" else target)
                }
            }
        } else {
            val baseUrl = store.getBaseUrl()
            val hasCookie = !CookieManager.getInstance().getCookie(baseUrl).isNullOrBlank()
            loadPath(if (hasCookie && !store.isExplicitLogout()) "/admin" else target)
        }
    }

    private fun loadPath(path: String) {
        val baseUrl = store.getBaseUrl()
        val cleanPath = if (path.startsWith("/")) path else "/$path"
        binding.offlineOverlay.visibility = View.GONE
        binding.webView.loadUrl("$baseUrl$cleanPath")
    }

    private fun setupBackNavigation() {
        onBackPressedDispatcher.addCallback(
            this,
            object : OnBackPressedCallback(true) {
                override fun handleOnBackPressed() {
                    if (binding.lockOverlay.visibility == View.VISIBLE) {
                        moveTaskToBack(true)
                        return
                    }
                    if (binding.webView.canGoBack()) {
                        binding.webView.goBack()
                    } else {
                        moveTaskToBack(true)
                    }
                }
            },
        )
    }

    /* ---------- Security Lock Overlay ---------- */

    private fun setupLockPad() {
        val keys = mapOf(
            binding.key0 to "0",
            binding.key1 to "1",
            binding.key2 to "2",
            binding.key3 to "3",
            binding.key4 to "4",
            binding.key5 to "5",
            binding.key6 to "6",
            binding.key7 to "7",
            binding.key8 to "8",
            binding.key9 to "9",
        )
        keys.forEach { (btn, digit) ->
            btn.setOnClickListener { onPinDigit(digit) }
        }
        binding.keyDel.setOnClickListener {
            if (enteredPin.isNotEmpty()) {
                enteredPin.deleteCharAt(enteredPin.length - 1)
                renderPinDots()
            }
        }
        binding.keyBio.setOnClickListener { triggerBiometricPrompt() }
        binding.btnFingerprintUnlock.setOnClickListener { triggerBiometricPrompt() }
    }

    private fun showLockOverlay() {
        enteredPin.clear()
        binding.lockErrorText.text = ""
        val hasPin = store.hasPin()
        val canBio = store.isBiometricEnabled() && store.canUseBiometric(this)

        binding.pinDotsView.visibility = if (hasPin) View.VISIBLE else View.GONE
        binding.keyBio.visibility = if (canBio) View.VISIBLE else View.INVISIBLE
        binding.btnFingerprintUnlock.visibility = if (canBio) View.VISIBLE else View.GONE
        binding.lockSubtitle.text = when {
            hasPin && canBio -> "Enter your PIN or use Fingerprint to continue"
            canBio -> "Use Fingerprint to unlock CarrotHost Admin"
            else -> "Enter your PIN to continue"
        }

        renderPinDots()
        binding.lockOverlay.visibility = View.VISIBLE

        if (canBio && !biometricShowing) {
            binding.lockOverlay.post { triggerBiometricPrompt() }
        }
    }

    private fun hideLockOverlay() {
        binding.lockOverlay.visibility = View.GONE
        (application as CarrotHostApp).needsUnlock = false
        enteredPin.clear()
    }

    private fun onPinDigit(digit: String) {
        if (!store.hasPin()) return
        val lockout = store.getPinLockoutRemainingSeconds()
        if (lockout > 0) {
            binding.lockErrorText.text = "Too many attempts. Try again in ${lockout}s."
            return
        }

        val targetLen = store.getPinLength()
        if (enteredPin.length < targetLen) {
            enteredPin.append(digit)
            renderPinDots()
        }

        if (enteredPin.length == targetLen) {
            if (store.verifyPin(enteredPin.toString())) {
                hideLockOverlay()
                ensureInitialLoad()
            } else {
                enteredPin.clear()
                renderPinDots()
                val rem = store.getPinLockoutRemainingSeconds()
                binding.lockErrorText.text = if (rem > 0) {
                    "Incorrect PIN. Locked for ${rem}s."
                } else {
                    "Incorrect PIN. Please try again."
                }
            }
        }
    }

    private fun renderPinDots() {
        val len = store.getPinLength()
        val filled = enteredPin.length
        val dots = (0 until len).joinToString(" ") { idx -> if (idx < filled) "●" else "○" }
        binding.pinDotsView.text = dots
    }

    private fun triggerBiometricPrompt() {
        if (!store.isBiometricEnabled() || !store.canUseBiometric(this) || biometricShowing) return
        biometricShowing = true

        val executor = ContextCompat.getMainExecutor(this)
        val prompt = BiometricPrompt(
            this,
            executor,
            object : BiometricPrompt.AuthenticationCallback() {
                override fun onAuthenticationSucceeded(result: BiometricPrompt.AuthenticationResult) {
                    super.onAuthenticationSucceeded(result)
                    biometricShowing = false
                    hideLockOverlay()
                    ensureInitialLoad()
                }

                override fun onAuthenticationError(errorCode: Int, errString: CharSequence) {
                    super.onAuthenticationError(errorCode, errString)
                    biometricShowing = false
                    if (!store.hasPin() && errorCode != BiometricPrompt.ERROR_USER_CANCELED) {
                        binding.lockErrorText.text = errString
                    }
                }

                override fun onAuthenticationFailed() {
                    super.onAuthenticationFailed()
                    binding.lockErrorText.text = "Fingerprint not recognized. Try again."
                }
            },
        )

        val info = BiometricPrompt.PromptInfo.Builder()
            .setTitle("Unlock CarrotHost Admin")
            .setSubtitle("Verify your fingerprint to access the admin panel")
            .setNegativeButtonText(if (store.hasPin()) "Use PIN" else "Cancel")
            .build()

        prompt.authenticate(info)
    }

    private fun requestNotificationPermissionIfNeeded() {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            if (ContextCompat.checkSelfPermission(this, Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED) {
                notifPermissionLauncher.launch(Manifest.permission.POST_NOTIFICATIONS)
            }
        }
    }
}
