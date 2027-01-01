package id.my.vist.owner

import android.annotation.SuppressLint
import android.app.Activity
import android.content.Context
import android.content.Intent
import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.net.Uri
import android.net.http.SslError
import android.os.Build
import android.os.Bundle
import android.util.Base64
import java.io.ByteArrayOutputStream
import android.text.InputType
import android.view.View
import android.view.WindowManager
import android.webkit.CookieManager
import android.webkit.ValueCallback
import android.webkit.WebChromeClient
import android.webkit.WebResourceError
import android.webkit.SslErrorHandler
import android.webkit.WebResourceRequest
import android.webkit.WebResourceResponse
import android.webkit.WebSettings
import android.webkit.WebView
import android.webkit.WebViewClient
import android.widget.EditText
import android.widget.LinearLayout
import android.widget.ProgressBar
import android.widget.TextView
import android.widget.Toast
import androidx.activity.OnBackPressedCallback
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AlertDialog
import androidx.appcompat.app.AppCompatActivity
import androidx.biometric.BiometricManager
import androidx.biometric.BiometricPrompt
import androidx.core.content.ContextCompat
import androidx.swiperefreshlayout.widget.SwipeRefreshLayout
import com.google.android.material.appbar.MaterialToolbar
import com.google.android.material.bottomnavigation.BottomNavigationView
import com.google.android.material.button.MaterialButton
import org.json.JSONObject
import java.util.concurrent.Executors

class MainActivity : AppCompatActivity() {

    companion object {
        private const val DEFAULT_PANEL_URL = "https://vist.my.id/v-ctrl-9x7k2m"
        private const val PUBLIC_BASE_URL = "https://vist.my.id"
        private const val AUTO_LOCK_MS = 120_000L
        private const val PREF_SCREEN_SHIELD = "iso_screen_shield"
    }

    private lateinit var mainContainer: LinearLayout
    private lateinit var lockOverlay: LinearLayout
    private lateinit var errorOverlay: LinearLayout
    private lateinit var topToolbar: MaterialToolbar
    private lateinit var ownerBottomNav: BottomNavigationView
    private lateinit var webProgress: ProgressBar
    private lateinit var swipeRefresh: SwipeRefreshLayout
    private lateinit var webView: WebView
    private lateinit var btnUnlockBio: MaterialButton
    private lateinit var btnRetryWeb: MaterialButton
    private lateinit var tvLockHint: TextView
    private lateinit var tvLockStatus: TextView
    private lateinit var tvErrorDetail: TextView

    private val io = Executors.newSingleThreadExecutor()
    private var unlocked = false
    private var webInitialized = false
    private var syncingBottomNav = false
    private var lastBackgroundAt = 0L
    private var pendingShareUrl: String? = null
    private var pendingSharePhotoB64: String? = null
    private var pendingOpenPartner: Boolean = false
    private var filePathCallback: ValueCallback<Array<Uri>>? = null

    private val fileChooserLauncher =
        registerForActivityResult(ActivityResultContracts.StartActivityForResult()) { result ->
            val cb = filePathCallback
            filePathCallback = null
            if (cb == null) return@registerForActivityResult
            if (result.resultCode == Activity.RESULT_OK && result.data != null) {
                val data = result.data!!
                val clip = data.clipData
                val uris = mutableListOf<Uri>()
                if (clip != null) {
                    for (i in 0 until clip.itemCount) {
                        clip.getItemAt(i)?.uri?.let { uris.add(it) }
                    }
                } else {
                    data.data?.let { uris.add(it) }
                }
                cb.onReceiveValue(if (uris.isNotEmpty()) uris.toTypedArray() else null)
            } else {
                cb.onReceiveValue(null)
            }
        }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        applyScreenShield()
        setContentView(R.layout.activity_main)

        mainContainer = findViewById(R.id.mainContainer)
        lockOverlay = findViewById(R.id.lockOverlay)
        errorOverlay = findViewById(R.id.errorOverlay)
        topToolbar = findViewById(R.id.topToolbar)
        ownerBottomNav = findViewById(R.id.ownerBottomNav)
        webProgress = findViewById(R.id.webProgress)
        swipeRefresh = findViewById(R.id.swipeRefresh)
        webView = findViewById(R.id.webView)
        btnUnlockBio = findViewById(R.id.btnUnlockBio)
        btnRetryWeb = findViewById(R.id.btnRetryWeb)
        tvLockHint = findViewById(R.id.tvLockHint)
        tvLockStatus = findViewById(R.id.tvLockStatus)
        tvErrorDetail = findViewById(R.id.tvErrorDetail)

        setupToolbar()
        setupBottomNav()
        setupWebView()
        setupBackNavigation()

        btnUnlockBio.setOnClickListener {
            tvLockStatus.text = ""
            promptBiometricUnlock()
        }

        btnRetryWeb.setOnClickListener {
            errorOverlay.visibility = View.GONE
            webView.reload()
        }

        extractShareIntent(intent)

        if (isBiometricAvailable()) {
            showLockAndPromptBio()
        } else {
            unlockIntoWebView()
        }
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        setIntent(intent)
        extractShareIntent(intent)
        if (unlocked && pendingOpenPartner) {
            openPartnerWithShareUrl()
        }
    }

    override fun onStop() {
        super.onStop()
        lastBackgroundAt = System.currentTimeMillis()
        try {
            CookieManager.getInstance().flush()
        } catch (_: Throwable) {
        }
    }

    override fun onResume() {
        super.onResume()
        applyScreenShield()
        if (unlocked && isBiometricAvailable() && lastBackgroundAt > 0L) {
            val elapsed = System.currentTimeMillis() - lastBackgroundAt
            if (elapsed >= AUTO_LOCK_MS) {
                lockScreenNow()
            }
        }
    }

    private fun prefs() = getSharedPreferences("vist_owner_prefs", Context.MODE_PRIVATE)
    private fun savedWidgetToken(): String = prefs().getString("widget_token", "").orEmpty()
    private fun panelUrl(): String = prefs().getString("panel_url", DEFAULT_PANEL_URL).orEmpty().ifBlank { DEFAULT_PANEL_URL }
    private fun adminTabUrl(tab: String): String = "${panelUrl().trimEnd('/')}?tab=$tab"
    private fun partnerUrl(): String = adminTabUrl("partner")
    private fun isScreenShieldEnabled(): Boolean = prefs().getBoolean(PREF_SCREEN_SHIELD, true)

    private fun applyScreenShield() {
        if (isScreenShieldEnabled()) {
            window.setFlags(
                WindowManager.LayoutParams.FLAG_SECURE,
                WindowManager.LayoutParams.FLAG_SECURE
            )
        } else {
            window.clearFlags(WindowManager.LayoutParams.FLAG_SECURE)
        }
    }

    private fun toggleScreenShield() {
        val next = !isScreenShieldEnabled()
        prefs().edit().putBoolean(PREF_SCREEN_SHIELD, next).apply()
        applyScreenShield()
        val msg = if (next) {
            "Layar Aman ISO aktif (anti-screenshot & rekam layar)."
        } else {
            "Layar Aman ISO dinonaktifkan sementara."
        }
        Toast.makeText(this, msg, Toast.LENGTH_LONG).show()
    }

    private fun isBiometricAvailable(): Boolean {
        val bm = BiometricManager.from(this)
        val res = bm.canAuthenticate(
            BiometricManager.Authenticators.BIOMETRIC_WEAK or
                BiometricManager.Authenticators.DEVICE_CREDENTIAL
        )
        return res == BiometricManager.BIOMETRIC_SUCCESS
    }

    private fun lockScreenNow() {
        unlocked = false
        showLockAndPromptBio()
    }

    private fun showLockAndPromptBio() {
        mainContainer.visibility = View.GONE
        lockOverlay.visibility = View.VISIBLE
        tvLockStatus.text = ""
        val email = prefs().getString("last_email", "").orEmpty()
        tvLockHint.text = if (email.isNotEmpty()) {
            "Verifikasi sidik jari untuk membuka panel $email"
        } else {
            "Verifikasi sidik jari atau kunci layar untuk membuka panel admin vist.my.id"
        }
        promptBiometricUnlock()
    }

    private fun promptBiometricUnlock() {
        if (!isBiometricAvailable()) {
            unlockIntoWebView()
            return
        }
        val executor = ContextCompat.getMainExecutor(this)
        val prompt = BiometricPrompt(
            this,
            executor,
            object : BiometricPrompt.AuthenticationCallback() {
                override fun onAuthenticationSucceeded(result: BiometricPrompt.AuthenticationResult) {
                    super.onAuthenticationSucceeded(result)
                    unlockIntoWebView()
                }

                override fun onAuthenticationError(errorCode: Int, errString: CharSequence) {
                    super.onAuthenticationError(errorCode, errString)
                    tvLockStatus.text = "Verifikasi dibatalkan. Ketuk tombol di atas untuk mencoba lagi."
                }

                override fun onAuthenticationFailed() {
                    super.onAuthenticationFailed()
                    tvLockStatus.text = "Sidik jari tidak cocok. Coba lagi."
                }
            }
        )
        val info = BiometricPrompt.PromptInfo.Builder()
            .setTitle("VIST Owner")
            .setSubtitle("Konfirmasi sidik jari untuk mengakses panel admin")
            .setAllowedAuthenticators(
                BiometricManager.Authenticators.BIOMETRIC_WEAK or
                    BiometricManager.Authenticators.DEVICE_CREDENTIAL
            )
            .build()
        prompt.authenticate(info)
    }

    private fun unlockIntoWebView() {
        unlocked = true
        lastBackgroundAt = 0L
        lockOverlay.visibility = View.GONE
        mainContainer.visibility = View.VISIBLE
        if (!webInitialized) {
            webInitialized = true
            if (pendingOpenPartner) {
                webView.loadUrl(partnerUrl())
            } else {
                webView.loadUrl(panelUrl())
            }
        } else if (pendingOpenPartner) {
            openPartnerWithShareUrl()
        }
    }

    private fun setupToolbar() {
        topToolbar.setOnMenuItemClickListener { item ->
            when (item.itemId) {
                R.id.action_refresh -> {
                    errorOverlay.visibility = View.GONE
                    webView.reload()
                    VistOwnerWidgetProvider.requestRefresh(this)
                    true
                }
                R.id.action_lock -> {
                    if (isBiometricAvailable()) {
                        lockScreenNow()
                    } else {
                        Toast.makeText(this, "Aktifkan sidik jari atau kunci layar di pengaturan HP dulu.", Toast.LENGTH_LONG).show()
                    }
                    true
                }
                R.id.action_frontend_hub -> {
                    showFrontendControlDialog()
                    true
                }
                R.id.action_screen_shield -> {
                    toggleScreenShield()
                    true
                }
                R.id.action_iso_audit -> {
                    showIsoAuditDialog()
                    true
                }
                R.id.action_pantau_artikel -> {
                    loadInternalUrl(adminTabUrl("pantau-artikel"))
                    true
                }
                R.id.action_widget_sync -> {
                    showWidgetSyncDialog()
                    true
                }
                R.id.action_panel_path -> {
                    showPanelPathDialog()
                    true
                }
                R.id.action_open_browser -> {
                    val url = webView.url ?: panelUrl()
                    try {
                        startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(url)))
                    } catch (_: Throwable) {
                    }
                    true
                }
                R.id.action_logout -> {
                    AlertDialog.Builder(this)
                        .setTitle("Keluar & Hapus Sesi?")
                        .setMessage("Sesi login panel admin dan token widget di HP ini akan dihapus.")
                        .setPositiveButton("Keluar") { _, _ ->
                            CookieManager.getInstance().removeAllCookies(null)
                            CookieManager.getInstance().flush()
                            prefs().edit().remove("api_token").remove("widget_token").apply()
                            VistOwnerWidgetProvider.requestRefresh(this)
                            webView.loadUrl(panelUrl())
                            Toast.makeText(this, "Sesi berhasil dihapus.", Toast.LENGTH_SHORT).show()
                        }
                        .setNegativeButton("Batal", null)
                        .show()
                    true
                }
                else -> false
            }
        }
    }

    private fun setupBottomNav() {
        ownerBottomNav.setOnItemSelectedListener { item ->
            if (syncingBottomNav) return@setOnItemSelectedListener true
            when (item.itemId) {
                R.id.nav_overview -> {
                    loadInternalUrl(adminTabUrl("overview"))
                    true
                }
                R.id.nav_properties -> {
                    loadInternalUrl(adminTabUrl("properti"))
                    true
                }
                R.id.nav_partner -> {
                    loadInternalUrl(adminTabUrl("partner"))
                    true
                }
                R.id.nav_frontend -> {
                    showFrontendControlDialog()
                    true
                }
                R.id.nav_security -> {
                    loadInternalUrl(adminTabUrl("keamanan"))
                    true
                }
                else -> false
            }
        }
        ownerBottomNav.setOnItemReselectedListener { item ->
            if (item.itemId == R.id.nav_frontend) {
                showFrontendControlDialog()
            } else {
                errorOverlay.visibility = View.GONE
                webView.reload()
            }
        }
    }

    private fun loadInternalUrl(url: String) {
        errorOverlay.visibility = View.GONE
        webView.loadUrl(url)
    }

    private fun syncBottomNavSelection(url: String) {
        val targetId = when {
            url.contains("tab=properti") -> R.id.nav_properties
            url.contains("tab=partner") || url.contains("tab=pantau-artikel") -> R.id.nav_partner
            url.contains("tab=keamanan") || url.contains("tab=sistem") -> R.id.nav_security
            url.contains("/v-ctrl-") || url.contains("admin.php") -> R.id.nav_overview
            else -> R.id.nav_frontend
        }
        if (ownerBottomNav.selectedItemId != targetId) {
            syncingBottomNav = true
            ownerBottomNav.selectedItemId = targetId
            syncingBottomNav = false
        }
    }

    private fun showFrontendControlDialog() {
        val routes = listOf(
            "Beranda Utama (Hero 10 Slide)" to "$PUBLIC_BASE_URL/",
            "Olahraga Urban" to "$PUBLIC_BASE_URL/olahraga-urban",
            "Tempat Laundry" to "$PUBLIC_BASE_URL/laundry",
            "Hunian: Kos & Indekos" to "$PUBLIC_BASE_URL/kategori/kos",
            "Hunian: Homestay & Villa" to "$PUBLIC_BASE_URL/kategori/homestay",
            "Hunian: Apartemen" to "$PUBLIC_BASE_URL/kategori/apartemen",
            "Hunian: Penginapan & Hotel" to "$PUBLIC_BASE_URL/kategori/penginapan",
            "Sentra Oleh-Oleh Nusantara" to "$PUBLIC_BASE_URL/kategori/oleh-oleh",
            "Rental Mobil & Motor" to "$PUBLIC_BASE_URL/kategori/rental",
            "Artikel & Panduan Wisata" to "$PUBLIC_BASE_URL/artikel",
            "Admin: Moderasi Properti" to adminTabUrl("properti"),
            "Admin: Konten & Tampilan" to adminTabUrl("konten"),
            "Owner: Pantau Artikel & Komisi" to adminTabUrl("pantau-artikel"),
            "Admin: Partner & Afiliasi" to adminTabUrl("partner"),
            "Admin: Interaksi & Komentar" to adminTabUrl("interaksi"),
            "Admin: Statistik & Destinasi" to adminTabUrl("analitik"),
            "Syarat & Ketentuan (Pasal 1-6)" to "$PUBLIC_BASE_URL/syarat-ketentuan",
            "Kebijakan Privasi (UU PDP)" to "$PUBLIC_BASE_URL/kebijakan-privasi",
            "Admin: Pemilik & Laporan Legal" to adminTabUrl("pengguna")
        )
        val labels = routes.map { it.first }.toTypedArray()
        AlertDialog.Builder(this)
            .setTitle("Menu Utama VIST A-Z")
            .setItems(labels) { _, which ->
                loadInternalUrl(routes[which].second)
            }
            .setNegativeButton("Tutup", null)
            .show()
    }

    private fun showIsoAuditDialog() {
        val shieldLabel = if (isScreenShieldEnabled()) "Aktif ✓" else "Nonaktif"
        val items = arrayOf(
            "Panel Keamanan & WAF Live",
            "Status Kesehatan Sistem & Server",
            "Sitemap XML Dinamis (A–Z)",
            "RFC 9116 security.txt",
            "Layar Aman ISO Anti-Screenshot ($shieldLabel)",
            "Buka Audit Internet.nl di Browser"
        )
        AlertDialog.Builder(this)
            .setTitle("Audit Keamanan & Standar ISO")
            .setItems(items) { _, which ->
                when (which) {
                    0 -> loadInternalUrl(adminTabUrl("keamanan"))
                    1 -> loadInternalUrl(adminTabUrl("sistem"))
                    2 -> loadInternalUrl("$PUBLIC_BASE_URL/sitemap.xml")
                    3 -> loadInternalUrl("$PUBLIC_BASE_URL/.well-known/security.txt")
                    4 -> toggleScreenShield()
                    5 -> {
                        try {
                            startActivity(Intent(Intent.ACTION_VIEW, Uri.parse("https://internet.nl/site/vist.my.id/")))
                        } catch (_: Throwable) {
                        }
                    }
                }
            }
            .setNegativeButton("Tutup", null)
            .show()
    }

    @SuppressLint("SetJavaScriptEnabled")
    private fun setupWebView() {
        swipeRefresh.setColorSchemeColors(ContextCompat.getColor(this, R.color.vist_teal))
        swipeRefresh.setOnRefreshListener {
            errorOverlay.visibility = View.GONE
            webView.reload()
        }
        webView.setOnScrollChangeListener { _, _, scrollY, _, _ ->
            swipeRefresh.isEnabled = scrollY == 0
        }

        val cm = CookieManager.getInstance()
        cm.setAcceptCookie(true)
        cm.setAcceptThirdPartyCookies(webView, true)

        webView.settings.apply {
            javaScriptEnabled = true
            domStorageEnabled = true
            databaseEnabled = true
            allowFileAccess = true
            allowContentAccess = true
            useWideViewPort = true
            loadWithOverviewMode = true
            builtInZoomControls = false
            displayZoomControls = false
            setSupportZoom(false)
            mixedContentMode = WebSettings.MIXED_CONTENT_NEVER_ALLOW
            safeBrowsingEnabled = true
            @Suppress("DEPRECATION")
            allowFileAccessFromFileURLs = false
            @Suppress("DEPRECATION")
            allowUniversalAccessFromFileURLs = false
            userAgentString = "$userAgentString VistOwnerApp/2.3.2"
        }

        webView.webChromeClient = object : WebChromeClient() {
            override fun onProgressChanged(view: WebView?, newProgress: Int) {
                super.onProgressChanged(view, newProgress)
                if (newProgress in 1..99) {
                    webProgress.visibility = View.VISIBLE
                    webProgress.progress = newProgress
                } else {
                    webProgress.visibility = View.GONE
                    swipeRefresh.isRefreshing = false
                }
            }

            override fun onShowFileChooser(
                webView: WebView?,
                filePathCallback: ValueCallback<Array<Uri>>?,
                fileChooserParams: FileChooserParams?
            ): Boolean {
                this@MainActivity.filePathCallback?.onReceiveValue(null)
                this@MainActivity.filePathCallback = filePathCallback
                return try {
                    val intent = fileChooserParams?.createIntent() ?: Intent(Intent.ACTION_GET_CONTENT).apply {
                        addCategory(Intent.CATEGORY_OPENABLE)
                        type = "*/*"
                    }
                    fileChooserLauncher.launch(intent)
                    true
                } catch (_: Throwable) {
                    this@MainActivity.filePathCallback = null
                    false
                }
            }
        }

        webView.webViewClient = object : WebViewClient() {
            override fun shouldOverrideUrlLoading(view: WebView?, request: WebResourceRequest?): Boolean {
                val uri = request?.url ?: return false
                val scheme = uri.scheme?.lowercase().orEmpty()
                val host = uri.host?.lowercase().orEmpty()
                if (scheme == "https") {
                    val internal = host == "vist.my.id" ||
                        host.endsWith(".vist.my.id") ||
                        host == "challenges.cloudflare.com"
                    if (internal) return false
                }
                return try {
                    startActivity(Intent(Intent.ACTION_VIEW, uri))
                    true
                } catch (_: Throwable) {
                    false
                }
            }

            override fun onPageStarted(view: WebView?, url: String?, favicon: Bitmap?) {
                super.onPageStarted(view, url, favicon)
                errorOverlay.visibility = View.GONE
            }

            override fun onPageFinished(view: WebView?, url: String?) {
                super.onPageFinished(view, url)
                swipeRefresh.isRefreshing = false
                webProgress.visibility = View.GONE
                try {
                    CookieManager.getInstance().flush()
                } catch (_: Throwable) {
                }
                val u = url.orEmpty()
                syncBottomNavSelection(u)
                topToolbar.subtitle = when {
                    u.contains("tab=olahraga") -> "Padel & Olahraga ISO · vist.my.id"
                    u.contains("tab=laundry") -> "Laundry ISO 3758 · vist.my.id"
                    u.contains("tab=properti") -> "Moderasi Properti · vist.my.id"
                    u.contains("tab=konten") -> "Konten & Tema · vist.my.id"
                    u.contains("tab=partner") -> "Partner & Afiliasi · vist.my.id"
                    u.contains("tab=interaksi") -> "Interaksi & Komentar · vist.my.id"
                    u.contains("tab=analitik") -> "Analitik · vist.my.id"
                    u.contains("tab=pengguna") -> "Pemilik & Legal · vist.my.id"
                    u.contains("tab=keamanan") -> "Keamanan ISO · vist.my.id"
                    u.contains("tab=sistem") -> "Kesehatan Sistem · vist.my.id"
                    u.contains("/olahraga-urban") -> "Live Frontend · Padel & Sport"
                    u.contains("/laundry") -> "Live Frontend · Laundry ISO"
                    u.contains("/kategori/") -> "Live Frontend · Direktori A–Z"
                    u.contains("/artikel") -> "Live Frontend · Artikel Wisata"
                    u.contains("/syarat-ketentuan") -> "Legal · Syarat & Ketentuan"
                    u.contains("/kebijakan-privasi") -> "Legal · Privasi UU PDP"
                    u.contains("sitemap.xml") -> "Audit · Sitemap XML"
                    u.contains("security.txt") -> "Audit · RFC 9116 Security"
                    else -> "Panel ISO · vist.my.id"
                }
                if (pendingOpenPartner) {
                    if (u.contains("tab=partner")) {
                        injectPendingShareUrl()
                    } else if (u.contains(panelUrl().substringBefore("?")) && !u.contains("login")) {
                        webView.loadUrl(partnerUrl())
                    }
                }
            }

            override fun onReceivedError(
                view: WebView?,
                request: WebResourceRequest?,
                error: WebResourceError?
            ) {
                super.onReceivedError(view, request, error)
                if (request?.isForMainFrame == true) {
                    swipeRefresh.isRefreshing = false
                    webProgress.visibility = View.GONE
                    tvErrorDetail.text = "Gagal memuat vist.my.id (${error?.description ?: "koneksi terputus"})."
                    errorOverlay.visibility = View.VISIBLE
                }
            }

            override fun onReceivedHttpError(
                view: WebView?,
                request: WebResourceRequest?,
                errorResponse: WebResourceResponse?
            ) {
                super.onReceivedHttpError(view, request, errorResponse)
                val code = errorResponse?.statusCode ?: 0
                if (request?.isForMainFrame == true && (code >= 500 || code == 403)) {
                    swipeRefresh.isRefreshing = false
                    webProgress.visibility = View.GONE
                    tvErrorDetail.text = "Server merespons status HTTP $code. Ketuk Coba Lagi untuk memuat ulang."
                    errorOverlay.visibility = View.VISIBLE
                }
            }

            override fun onReceivedSslError(
                view: WebView?,
                handler: SslErrorHandler?,
                error: SslError?
            ) {
                handler?.cancel()
                swipeRefresh.isRefreshing = false
                webProgress.visibility = View.GONE
                tvErrorDetail.text = "Koneksi diblokir demi keamanan TLS/SSL (ISO/IEC 27001). Periksa jaringan Anda."
                errorOverlay.visibility = View.VISIBLE
            }
        }
    }

    private fun setupBackNavigation() {
        onBackPressedDispatcher.addCallback(this, object : OnBackPressedCallback(true) {
            override fun handleOnBackPressed() {
                if (!unlocked || lockOverlay.visibility == View.VISIBLE) {
                    moveTaskToBack(true)
                    return
                }
                if (webView.canGoBack()) {
                    webView.goBack()
                } else {
                    finish()
                }
            }
        })
    }

    private fun readSharedImageAsDataUrl(uri: Uri): String? {
        return try {
            contentResolver.openInputStream(uri)?.use { stream ->
                val bmp = BitmapFactory.decodeStream(stream) ?: return null
                val maxDim = 960
                val scale = if (bmp.width > maxDim || bmp.height > maxDim) {
                    maxDim.toFloat() / maxOf(bmp.width, bmp.height).toFloat()
                } else 1f
                val target = if (scale < 1f) {
                    Bitmap.createScaledBitmap(bmp, (bmp.width * scale).toInt().coerceAtLeast(1), (bmp.height * scale).toInt().coerceAtLeast(1), true)
                } else bmp
                val baos = ByteArrayOutputStream()
                target.compress(Bitmap.CompressFormat.JPEG, 82, baos)
                if (target !== bmp) target.recycle()
                bmp.recycle()
                "data:image/jpeg;base64," + Base64.encodeToString(baos.toByteArray(), Base64.NO_WRAP)
            }
        } catch (_: Throwable) {
            null
        }
    }

    @Suppress("DEPRECATION")
    private fun extractShareIntent(intent: Intent?) {
        if (intent == null) return
        val act = intent.action ?: return
        if (act != Intent.ACTION_SEND && act != Intent.ACTION_SEND_MULTIPLE) return

        val textParts = mutableListOf<String>()
        intent.getStringExtra(Intent.EXTRA_TEXT)?.let { if (it.isNotBlank()) textParts.add(it) }
        intent.getStringExtra(Intent.EXTRA_SUBJECT)?.let { if (it.isNotBlank()) textParts.add(it) }
        val clip = intent.clipData
        var imageUri: Uri? = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            intent.getParcelableExtra(Intent.EXTRA_STREAM, Uri::class.java)
        } else {
            intent.getParcelableExtra(Intent.EXTRA_STREAM) as? Uri
        }
        if (clip != null) {
            for (i in 0 until clip.itemCount) {
                val item = clip.getItemAt(i)
                item.text?.toString()?.let { if (it.isNotBlank()) textParts.add(it) }
                if (imageUri == null && item.uri != null) {
                    val mime = contentResolver.getType(item.uri).orEmpty()
                    if (mime.startsWith("image/") || (intent.type?.startsWith("image/") == true)) {
                        imageUri = item.uri
                    }
                }
            }
        }

        val combinedText = textParts.joinToString(" ")
        val urlMatch = Regex("https?://\\S+").find(combinedText)
        if (urlMatch != null) {
            pendingShareUrl = urlMatch.value.trimEnd('.', ',', ')', ']')
            pendingOpenPartner = true
        }
        if (imageUri != null) {
            val dataUrl = readSharedImageAsDataUrl(imageUri)
            if (dataUrl != null) {
                pendingSharePhotoB64 = dataUrl
                pendingOpenPartner = true
            }
        }
        if (intent.type?.startsWith("image/") == true || intent.type == "text/plain") {
            pendingOpenPartner = true
        }
    }

    private fun openPartnerWithShareUrl() {
        val current = webView.url.orEmpty()
        if (current.contains("tab=partner")) {
            injectPendingShareUrl()
        } else {
            webView.loadUrl(partnerUrl())
        }
    }

    private fun injectPendingShareUrl() {
        val urlToFill = pendingShareUrl
        val photoToFill = pendingSharePhotoB64
        pendingShareUrl = null
        pendingSharePhotoB64 = null
        pendingOpenPartner = false
        if (urlToFill == null && photoToFill == null) return

        val escapedUrl = if (urlToFill != null) JSONObject.quote(urlToFill) else "null"
        val escapedPhoto = if (photoToFill != null) JSONObject.quote(photoToFill) else "null"
        val js = """
            (function(){
                var u = $escapedUrl;
                var p = $escapedPhoto;
                var el = document.getElementById('affUrl') || document.querySelector('input[name="affiliate_url"]');
                if (el && u) {
                    el.value = u;
                    el.dispatchEvent(new Event('input', {bubbles:true}));
                    el.dispatchEvent(new Event('change', {bubbles:true}));
                    el.scrollIntoView({behavior:'smooth', block:'center'});
                    el.focus();
                }
                if (p) {
                    var b64El = document.getElementById('affSharedPhotoB64') || document.querySelector('input[name="shared_photo_b64"]');
                    if (b64El) {
                        b64El.value = p;
                        b64El.dispatchEvent(new Event('change', {bubbles:true}));
                    }
                    var prevImg = document.getElementById('affPhotoPreview');
                    var prevWrap = document.getElementById('affPhotoPreviewWrap');
                    if (prevImg) prevImg.src = p;
                    if (prevWrap) prevWrap.style.display = 'flex';
                    if (!u && prevWrap) prevWrap.scrollIntoView({behavior:'smooth', block:'center'});
                }
            })();
        """.trimIndent()
        webView.evaluateJavascript(js, null)
        val msg = when {
            urlToFill != null && photoToFill != null -> "Link & foto partner terisi otomatis di tab Mitra."
            photoToFill != null -> "Foto partner terisi otomatis di tab Mitra."
            else -> "Tautan partner ditempel otomatis di tab Mitra."
        }
        Toast.makeText(this, msg, Toast.LENGTH_LONG).show()
    }

    private fun showWidgetSyncDialog() {
        val hasToken = savedWidgetToken().isNotEmpty()
        val box = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(48, 24, 48, 8)
        }
        val statusTv = TextView(this).apply {
            text = if (hasToken) {
                "Status Widget 4x2: Terhubung ✓\nIsi ulang di bawah hanya jika ingin memperbarui token widget."
            } else {
                "Status Widget 4x2: Belum terhubung.\nMasuk sekali untuk mengaktifkan pembaruan otomatis Widget Layar Utama."
            }
            textSize = 13f
            setTextColor(ContextCompat.getColor(this@MainActivity, R.color.vist_muted))
            setPadding(0, 0, 0, 20)
        }
        val etEmail = EditText(this).apply {
            hint = "Email Owner"
            inputType = InputType.TYPE_TEXT_VARIATION_EMAIL_ADDRESS
            setText(prefs().getString("last_email", "").orEmpty())
        }
        val etPass = EditText(this).apply {
            hint = "Kata Sandi"
            inputType = InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_VARIATION_PASSWORD
        }
        val etTotp = EditText(this).apply {
            hint = "Kode 2FA (6 digit, jika aktif)"
            inputType = InputType.TYPE_CLASS_NUMBER
        }
        box.addView(statusTv)
        box.addView(etEmail)
        box.addView(etPass)
        box.addView(etTotp)

        AlertDialog.Builder(this)
            .setTitle("Sinkronkan Widget 4x2")
            .setView(box)
            .setPositiveButton("Hubungkan") { _, _ ->
                val email = etEmail.text.toString().trim()
                val pass = etPass.text.toString()
                val totp = etTotp.text.toString().trim()
                if (email.isEmpty() || pass.isEmpty()) {
                    Toast.makeText(this, "Email dan kata sandi wajib diisi.", Toast.LENGTH_SHORT).show()
                    return@setPositiveButton
                }
                Toast.makeText(this, "Menghubungkan widget...", Toast.LENGTH_SHORT).show()
                io.execute {
                    val r = VistApiClient.post("login", JSONObject().apply {
                        put("email", email)
                        put("password", pass)
                        put("totp", totp)
                    })
                    runOnUiThread {
                        val wToken = r.json.optString("widget_token").ifEmpty { r.json.optString("token") }
                        if (r.ok && wToken.isNotEmpty()) {
                            prefs().edit()
                                .putString("api_token", r.json.optString("token"))
                                .putString("widget_token", wToken)
                                .putString("last_email", email)
                                .apply()
                            VistOwnerWidgetProvider.requestRefresh(this)
                            Toast.makeText(this, "Widget 4x2 berhasil terhubung ✓", Toast.LENGTH_LONG).show()
                        } else {
                            Toast.makeText(this, r.error.ifEmpty { "Gagal menghubungkan widget." }, Toast.LENGTH_LONG).show()
                        }
                    }
                }
            }
            .setNegativeButton("Tutup", null)
            .show()
    }

    private fun showPanelPathDialog() {
        val et = EditText(this).apply {
            setText(panelUrl())
            inputType = InputType.TYPE_TEXT_VARIATION_URI
            setPadding(48, 32, 48, 24)
        }
        AlertDialog.Builder(this)
            .setTitle("Alamat Panel Owner")
            .setMessage("Masukkan URL lengkap gerbang admin VIST (default: https://vist.my.id/v-ctrl-9x7k2m)")
            .setView(et)
            .setPositiveButton("Simpan & Buka") { _, _ ->
                val raw = et.text.toString().trim()
                if (raw.startsWith("https://")) {
                    prefs().edit().putString("panel_url", raw).apply()
                    webView.loadUrl(raw)
                } else {
                    Toast.makeText(this, "URL harus diawali https://", Toast.LENGTH_SHORT).show()
                }
            }
            .setNegativeButton("Batal", null)
            .show()
    }
}
