package id.my.vist.owner

import android.annotation.SuppressLint
import android.app.DownloadManager
import android.content.Context
import android.content.Intent
import android.net.Uri
import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.util.Base64
import androidx.core.content.IntentCompat
import org.json.JSONObject
import java.io.ByteArrayOutputStream
import android.os.Bundle
import android.os.Environment
import android.os.SystemClock
import android.view.View
import android.view.WindowManager
import android.webkit.CookieManager
import android.webkit.JavascriptInterface
import android.webkit.URLUtil
import android.webkit.ValueCallback
import android.webkit.WebChromeClient
import android.webkit.WebResourceError
import android.webkit.WebResourceRequest
import android.webkit.WebSettings
import android.webkit.WebView
import android.webkit.WebViewClient
import android.widget.EditText
import android.widget.LinearLayout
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
import com.google.android.material.progressindicator.LinearProgressIndicator

class MainActivity : AppCompatActivity() {

    private lateinit var webView: WebView
    private lateinit var swipeRefresh: SwipeRefreshLayout
    private lateinit var progressBar: LinearProgressIndicator
    private lateinit var bottomNav: BottomNavigationView
    private lateinit var topToolbar: MaterialToolbar
    private lateinit var lockOverlay: LinearLayout
    private lateinit var offlineOverlay: LinearLayout

    private var filePathCallback: ValueCallback<Array<Uri>>? = null
    private var isUnlocked = false
    private var lastPausedAt = 0L
    private var suppressNavSelection = false
    private var pendingShareUrl: String? = null
    private var pendingShareTitle: String? = null
    private var pendingSharePhotoDataUrl: String? = null
    private var pendingSharePhotoName: String = "shared_product.jpg"
    @Volatile private var currentHost: String = ""

    private val allowedHosts = setOf(
        "vist.my.id",
        "www.vist.my.id",
        "challenges.cloudflare.com"
    )

    private val fileChooserLauncher = registerForActivityResult(
        ActivityResultContracts.StartActivityForResult()
    ) { result ->
        val uris = WebChromeClient.FileChooserParams.parseResult(result.resultCode, result.data)
        filePathCallback?.onReceiveValue(uris)
        filePathCallback = null
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        window.setFlags(
            WindowManager.LayoutParams.FLAG_SECURE,
            WindowManager.LayoutParams.FLAG_SECURE
        )
        setContentView(R.layout.activity_main)

        webView = findViewById(R.id.ownerWebView)
        swipeRefresh = findViewById(R.id.swipeRefresh)
        progressBar = findViewById(R.id.progressBar)
        bottomNav = findViewById(R.id.bottomNav)
        topToolbar = findViewById(R.id.topToolbar)
        lockOverlay = findViewById(R.id.lockOverlay)
        offlineOverlay = findViewById(R.id.offlineOverlay)

        findViewById<MaterialButton>(R.id.unlockButton).setOnClickListener {
            promptUnlock()
        }

        findViewById<MaterialButton>(R.id.retryButton).setOnClickListener {
            offlineOverlay.visibility = View.GONE
            webView.reload()
        }

        setupToolbar()
        setupBottomNav()
        setupWebView()
        setupBackNavigation()

        swipeRefresh.setColorSchemeResources(R.color.vist_teal)
        swipeRefresh.setOnRefreshListener {
            offlineOverlay.visibility = View.GONE
            webView.reload()
        }

        if (!handleShareIntent(intent)) {
            webView.loadUrl(panelUrl("overview"))
        }
        promptUnlock()
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        setIntent(intent)
        handleShareIntent(intent)
    }

    inner class ShareBridge {
        @JavascriptInterface
        fun hasPendingShare(): Boolean {
            if (currentHost != "vist.my.id" && currentHost != "www.vist.my.id") return false
            return pendingShareUrl != null || pendingShareTitle != null || pendingSharePhotoDataUrl != null
        }

        @JavascriptInterface
        fun consumePendingShare(): String {
            if (!hasPendingShare()) return ""
            val payload = JSONObject().apply {
                pendingShareUrl?.let { put("url", it) }
                pendingShareTitle?.let { put("title", it) }
                pendingSharePhotoDataUrl?.let {
                    put("photoDataUrl", it)
                    put("photoName", pendingSharePhotoName)
                }
            }
            pendingShareUrl = null
            pendingShareTitle = null
            pendingSharePhotoDataUrl = null
            return payload.toString()
        }

        @JavascriptInterface
        fun syncWidgetToken(token: String?) {
            if (currentHost != "vist.my.id" && currentHost != "www.vist.my.id") return
            val clean = token?.trim().orEmpty()
            if (clean.length < 32) return
            val prefs = getSharedPreferences("vist_owner_prefs", Context.MODE_PRIVATE)
            if (prefs.getString("widget_token", "") != clean) {
                prefs.edit().putString("widget_token", clean).apply()
            }
            VistOwnerWidgetProvider.requestRefresh(applicationContext)
        }
    }

    private fun handleShareIntent(intent: Intent?): Boolean {
        if (intent == null || (intent.action != Intent.ACTION_SEND && intent.action != Intent.ACTION_SEND_MULTIPLE)) return false
        var foundAny = false

        val textParts = mutableListOf<String>()
        intent.getStringExtra(Intent.EXTRA_SUBJECT)?.trim()?.takeIf { it.isNotEmpty() }?.let { textParts.add(it) }
        intent.getStringExtra(Intent.EXTRA_TEXT)?.trim()?.takeIf { it.isNotEmpty() }?.let { textParts.add(it) }
        val clip = intent.clipData
        var imageUri: Uri? = if (intent.action == Intent.ACTION_SEND_MULTIPLE) {
            IntentCompat.getParcelableArrayListExtra(intent, Intent.EXTRA_STREAM, Uri::class.java)?.firstOrNull()
        } else {
            IntentCompat.getParcelableExtra(intent, Intent.EXTRA_STREAM, Uri::class.java)
        }
        if (clip != null) {
            for (i in 0 until clip.itemCount) {
                val item = clip.getItemAt(i)
                if (imageUri == null && item.uri != null) {
                    val mime = contentResolver.getType(item.uri)?.lowercase().orEmpty()
                    if (mime.startsWith("image/") || intent.type?.startsWith("image/") == true) {
                        imageUri = item.uri
                    }
                }
                val txt = item.coerceToText(this)?.toString()?.trim().orEmpty()
                if (txt.isNotEmpty() && !textParts.contains(txt)) {
                    textParts.add(txt)
                }
            }
        }

        val combinedText = textParts.joinToString(" ").trim()
        if (combinedText.isNotEmpty()) {
            val urlRegex = Regex("https?://[^\\s<>]+", RegexOption.IGNORE_CASE)
            val match = urlRegex.find(combinedText)
            if (match != null) {
                var rawUrl = match.value.trimEnd { ch -> ch == '.' || ch == ',' || ch == ')' || ch == ']' }
                if (rawUrl.startsWith("http://", ignoreCase = true)) {
                    rawUrl = "https://" + rawUrl.substring(7)
                }
                pendingShareUrl = rawUrl
                foundAny = true
            }
            val cleanedTitle = combinedText
                .replace(urlRegex, "")
                .replace(Regex("\\s+"), " ")
                .trim()
                .take(120)
            if (cleanedTitle.length >= 3) {
                pendingShareTitle = cleanedTitle
                foundAny = true
            }
        }

        if (imageUri != null) {
            val encoded = encodeSharedImage(imageUri)
            if (encoded != null) {
                pendingSharePhotoDataUrl = encoded
                pendingSharePhotoName = "vist_share_${System.currentTimeMillis()}.jpg"
                foundAny = true
            }
        }

        if (!foundAny) return false
        Toast.makeText(this, "Menerima data ke tab Partner VIST...", Toast.LENGTH_SHORT).show()
        val curUrl = webView.url.orEmpty()
        if (curUrl.contains("tab=partner")) {
            dispatchPendingShareIfReady(webView, curUrl)
        } else {
            webView.loadUrl(panelUrl("partner"))
        }
        return true
    }

    private fun encodeSharedImage(uri: Uri): String? {
        return try {
            val bytes = contentResolver.openInputStream(uri)?.use { it.readBytes() } ?: return null
            if (bytes.isEmpty() || bytes.size > 12 * 1024 * 1024) return null
            val opts = BitmapFactory.Options().apply { inJustDecodeBounds = true }
            BitmapFactory.decodeByteArray(bytes, 0, bytes.size, opts)
            var sample = 1
            while (opts.outWidth / sample > 1920 || opts.outHeight / sample > 1920) {
                sample *= 2
            }
            val decOpts = BitmapFactory.Options().apply { inSampleSize = sample }
            val rawBmp = BitmapFactory.decodeByteArray(bytes, 0, bytes.size, decOpts) ?: return null
            val maxDim = 960
            val bmp = if (rawBmp.width > maxDim || rawBmp.height > maxDim) {
                val scale = maxDim.toFloat() / maxOf(rawBmp.width, rawBmp.height).toFloat()
                val w = maxOf(1, (rawBmp.width * scale).toInt())
                val h = maxOf(1, (rawBmp.height * scale).toInt())
                val scaled = Bitmap.createScaledBitmap(rawBmp, w, h, true)
                if (scaled !== rawBmp) rawBmp.recycle()
                scaled
            } else {
                rawBmp
            }
            val out = ByteArrayOutputStream()
            bmp.compress(Bitmap.CompressFormat.JPEG, 86, out)
            bmp.recycle()
            val b64 = Base64.encodeToString(out.toByteArray(), Base64.NO_WRAP)
            "data:image/jpeg;base64,$b64"
        } catch (_: Exception) {
            null
        }
    }

    private fun dispatchPendingShareIfReady(view: WebView?, url: String?) {
        if (view == null || url.isNullOrBlank()) return
        val parsed = Uri.parse(url)
        val tab = parsed.getQueryParameter("tab") ?: ""
        if (tab != "partner" && !url.contains(getPanelSlug())) return
        if (pendingShareUrl == null && pendingShareTitle == null && pendingSharePhotoDataUrl == null) return
        val jsScript = """
            (function(){
              var tries = 0;
              function applyShare(){
                tries++;
                var urlEl = document.getElementById('affUrl');
                if(!urlEl){
                  if(tries < 20) setTimeout(applyShare, 250);
                  return;
                }
                if(!window.VistAndroidShare || !window.VistAndroidShare.hasPendingShare()) return;
                var raw = window.VistAndroidShare.consumePendingShare();
                if(!raw) return;
                var p = JSON.parse(raw);
                if(typeof window.vistReceiveAndroidShare === 'function'){
                  window.vistReceiveAndroidShare(p);
                  return;
                }
                var catEl = document.getElementById('affCat');
                var hintEl = document.getElementById('affHint');
                var b64El = document.getElementById('affSharedPhotoB64');
                var fileEl = document.getElementById('affPhotoFile');
                var prevWrap = document.getElementById('affPhotoPreviewWrap');
                var prevImg = document.getElementById('affPhotoPreview');
                var stEl = document.getElementById('geminiAffStatus');
                var btn = document.getElementById('btnGeminiAffCopy');
                if(p.url){
                  urlEl.value = p.url;
                  urlEl.dispatchEvent(new Event('change', {bubbles:true}));
                  if(catEl) catEl.value = 'auto';
                }
                if(p.title && hintEl) hintEl.value = p.title;
                if(p.photoDataUrl){
                  if(b64El) b64El.value = p.photoDataUrl;
                  if(prevImg && prevWrap){ prevImg.src = p.photoDataUrl; prevWrap.style.display = 'flex'; }
                  if(fileEl && typeof DataTransfer !== 'undefined'){
                    try{
                      var bin = atob(p.photoDataUrl.split(',')[1] || '');
                      var u8 = new Uint8Array(bin.length);
                      for(var i=0;i<bin.length;i++) u8[i]=bin.charCodeAt(i);
                      var dt = new DataTransfer();
                      dt.items.add(new File([u8], p.photoName || 'shared_product.jpg', {type:'image/jpeg'}));
                      fileEl.files = dt.files;
                    }catch(e){}
                  }
                }
                if(stEl) stEl.textContent = 'Data dari Share Android berhasil diisi otomatis.';
                urlEl.scrollIntoView({behavior:'smooth', block:'center'});
                if(p.url && btn && !btn.disabled) setTimeout(function(){ btn.click(); }, 300);
              }
              applyShare();
            })();
        """.trimIndent()
        view.evaluateJavascript(jsScript, null)
    }

    override fun onPause() {
        super.onPause()
        lastPausedAt = SystemClock.elapsedRealtime()
    }

    override fun onResume() {
        super.onResume()
        if (isUnlocked && lastPausedAt > 0L) {
            val elapsed = SystemClock.elapsedRealtime() - lastPausedAt
            if (elapsed > 60_000L) {
                lockScreen()
                promptUnlock()
            }
        }
    }

    private fun getPanelSlug(): String {
        val prefs = getSharedPreferences("vist_owner_prefs", Context.MODE_PRIVATE)
        val raw = prefs.getString("panel_slug", "v-ctrl-9x7k2m") ?: "v-ctrl-9x7k2m"
        return raw.trim().trim('/').ifEmpty { "v-ctrl-9x7k2m" }
    }

    private fun savePanelSlug(slug: String) {
        val clean = slug.trim().trim('/').ifEmpty { "v-ctrl-9x7k2m" }
        getSharedPreferences("vist_owner_prefs", Context.MODE_PRIVATE)
            .edit()
            .putString("panel_slug", clean)
            .apply()
    }

    private fun panelUrl(tab: String? = null): String {
        val base = "https://vist.my.id/${getPanelSlug()}"
        return if (tab.isNullOrBlank()) base else "$base?tab=$tab"
    }

    private fun setupToolbar() {
        topToolbar.setOnMenuItemClickListener { item ->
            when (item.itemId) {
                R.id.action_refresh -> {
                    offlineOverlay.visibility = View.GONE
                    webView.reload()
                    true
                }
                R.id.action_lock -> {
                    lockScreen()
                    true
                }
                R.id.action_reports -> {
                    webView.loadUrl(panelUrl("laporan"))
                    true
                }
                R.id.action_analytics -> {
                    webView.loadUrl(panelUrl("analitik"))
                    true
                }
                R.id.action_system -> {
                    webView.loadUrl(panelUrl("sistem"))
                    true
                }
                R.id.action_panel_path -> {
                    showSlugDialog()
                    true
                }
                R.id.action_logout -> {
                    confirmLogout()
                    true
                }
                else -> false
            }
        }
    }

    private fun setupBottomNav() {
        bottomNav.setOnItemSelectedListener { item ->
            if (suppressNavSelection) return@setOnItemSelectedListener true
            when (item.itemId) {
                R.id.nav_overview -> webView.loadUrl(panelUrl("overview"))
                R.id.nav_properties -> webView.loadUrl(panelUrl("properti"))
                R.id.nav_partner -> webView.loadUrl(panelUrl("partner"))
                R.id.nav_users -> webView.loadUrl(panelUrl("pengguna"))
                R.id.nav_security -> webView.loadUrl(panelUrl("keamanan"))
                else -> return@setOnItemSelectedListener false
            }
            true
        }
    }

    @SuppressLint("SetJavaScriptEnabled")
    private fun setupWebView() {
        val settings = webView.settings
        settings.javaScriptEnabled = true
        settings.domStorageEnabled = true
        settings.databaseEnabled = true
        settings.cacheMode = WebSettings.LOAD_DEFAULT
        settings.allowFileAccess = false
        settings.allowContentAccess = false
        settings.mixedContentMode = WebSettings.MIXED_CONTENT_NEVER_ALLOW
        settings.setSupportMultipleWindows(false)
        settings.builtInZoomControls = false
        settings.displayZoomControls = false
        settings.userAgentString = "${settings.userAgentString} VistOwnerApp/1.2.1"
        webView.addJavascriptInterface(ShareBridge(), "VistAndroidShare")

        val cookieManager = CookieManager.getInstance()
        cookieManager.setAcceptCookie(true)
        cookieManager.setAcceptThirdPartyCookies(webView, true)

        webView.webViewClient = object : WebViewClient() {
            override fun shouldOverrideUrlLoading(
                view: WebView?,
                request: WebResourceRequest?
            ): Boolean {
                val uri = request?.url ?: return false
                val scheme = uri.scheme?.lowercase() ?: ""
                if (scheme != "https") {
                    openExternal(uri)
                    return true
                }
                val host = uri.host?.lowercase() ?: ""
                if (host in allowedHosts) {
                    return false
                }
                openExternal(uri)
                return true
            }

            override fun onPageFinished(view: WebView?, url: String?) {
                swipeRefresh.isRefreshing = false
                progressBar.visibility = View.GONE
                CookieManager.getInstance().flush()
                currentHost = Uri.parse(url ?: "").host?.lowercase().orEmpty()
                syncTabFromUrl(url)
                dispatchPendingShareIfReady(view, url)
            }

            override fun onReceivedError(
                view: WebView?,
                request: WebResourceRequest?,
                error: WebResourceError?
            ) {
                if (request?.isForMainFrame == true) {
                    swipeRefresh.isRefreshing = false
                    progressBar.visibility = View.GONE
                    offlineOverlay.visibility = View.VISIBLE
                }
            }
        }

        webView.webChromeClient = object : WebChromeClient() {
            override fun onProgressChanged(view: WebView?, newProgress: Int) {
                if (newProgress in 1..99) {
                    progressBar.visibility = View.VISIBLE
                    progressBar.setProgressCompat(newProgress, true)
                } else {
                    progressBar.visibility = View.GONE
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
                    val intent = fileChooserParams?.createIntent() ?: return false
                    fileChooserLauncher.launch(intent)
                    true
                } catch (_: Exception) {
                    this@MainActivity.filePathCallback = null
                    false
                }
            }
        }

        webView.setDownloadListener { url, userAgent, contentDisposition, mimetype, _ ->
            try {
                val request = DownloadManager.Request(Uri.parse(url))
                val cookies = CookieManager.getInstance().getCookie(url)
                if (!cookies.isNullOrEmpty()) {
                    request.addRequestHeader("Cookie", cookies)
                }
                request.addRequestHeader("User-Agent", userAgent)
                val fileName = URLUtil.guessFileName(url, contentDisposition, mimetype)
                request.setTitle(fileName)
                request.setNotificationVisibility(DownloadManager.Request.VISIBILITY_VISIBLE_NOTIFY_COMPLETED)
                request.setDestinationInExternalPublicDir(Environment.DIRECTORY_DOWNLOADS, fileName)
                val dm = getSystemService(Context.DOWNLOAD_SERVICE) as DownloadManager
                dm.enqueue(request)
                Toast.makeText(this, "Mengunduh $fileName", Toast.LENGTH_SHORT).show()
            } catch (_: Exception) {
                openExternal(Uri.parse(url))
            }
        }
    }

    private fun syncTabFromUrl(url: String?) {
        if (url.isNullOrBlank()) return
        val tab = Uri.parse(url).getQueryParameter("tab") ?: "overview"
        val targetId = when (tab) {
            "overview" -> R.id.nav_overview
            "properti" -> R.id.nav_properties
            "partner" -> R.id.nav_partner
            "pengguna" -> R.id.nav_users
            "keamanan" -> R.id.nav_security
            else -> return
        }
        if (bottomNav.selectedItemId != targetId) {
            suppressNavSelection = true
            bottomNav.selectedItemId = targetId
            suppressNavSelection = false
        }
    }

    private fun setupBackNavigation() {
        onBackPressedDispatcher.addCallback(this, object : OnBackPressedCallback(true) {
            override fun handleOnBackPressed() {
                if (webView.canGoBack()) {
                    webView.goBack()
                } else {
                    finish()
                }
            }
        })
    }

    private fun openExternal(uri: Uri) {
        try {
            startActivity(Intent(Intent.ACTION_VIEW, uri))
        } catch (_: Exception) {
            Toast.makeText(this, "Tidak dapat membuka tautan eksternal.", Toast.LENGTH_SHORT).show()
        }
    }

    private fun lockScreen() {
        isUnlocked = false
        lockOverlay.visibility = View.VISIBLE
    }

    private fun unlockScreen() {
        isUnlocked = true
        lockOverlay.visibility = View.GONE
    }

    private fun promptUnlock() {
        val authenticators = BiometricManager.Authenticators.BIOMETRIC_STRONG or
            BiometricManager.Authenticators.BIOMETRIC_WEAK or
            BiometricManager.Authenticators.DEVICE_CREDENTIAL
        val bm = BiometricManager.from(this)
        if (bm.canAuthenticate(authenticators) != BiometricManager.BIOMETRIC_SUCCESS) {
            unlockScreen()
            return
        }

        val executor = ContextCompat.getMainExecutor(this)
        val prompt = BiometricPrompt(
            this,
            executor,
            object : BiometricPrompt.AuthenticationCallback() {
                override fun onAuthenticationSucceeded(result: BiometricPrompt.AuthenticationResult) {
                    unlockScreen()
                }

                override fun onAuthenticationError(errorCode: Int, errString: CharSequence) {
                    lockOverlay.visibility = View.VISIBLE
                }
            }
        )

        val info = BiometricPrompt.PromptInfo.Builder()
            .setTitle("Buka VIST Owner")
            .setSubtitle("Verifikasi identitas pemilik untuk masuk ke panel pengelolaan")
            .setAllowedAuthenticators(authenticators)
            .build()

        prompt.authenticate(info)
    }

    private fun showSlugDialog() {
        val input = EditText(this)
        input.setText(getPanelSlug())
        input.setSingleLine(true)
        val pad = (20 * resources.displayMetrics.density).toInt()
        val container = LinearLayout(this)
        container.setPadding(pad, pad / 2, pad, 0)
        container.addView(input, LinearLayout.LayoutParams(
            LinearLayout.LayoutParams.MATCH_PARENT,
            LinearLayout.LayoutParams.WRAP_CONTENT
        ))

        AlertDialog.Builder(this)
            .setTitle("Alamat Panel Admin")
            .setMessage("Masukkan slug panel rahasia setelah vist.my.id/")
            .setView(container)
            .setNegativeButton("Batal", null)
            .setPositiveButton("Simpan") { _, _ ->
                savePanelSlug(input.text.toString())
                webView.loadUrl(panelUrl("overview"))
                Toast.makeText(this, "Alamat panel diperbarui.", Toast.LENGTH_SHORT).show()
            }
            .show()
    }

    private fun confirmLogout() {
        AlertDialog.Builder(this)
            .setTitle("Keluar Sesi Owner?")
            .setMessage("Sesi login dan cookie lokal di aplikasi ini akan dihapus.")
            .setNegativeButton("Batal", null)
            .setPositiveButton("Keluar") { _, _ ->
                CookieManager.getInstance().removeAllCookies(null)
                CookieManager.getInstance().flush()
                webView.clearCache(true)
                webView.loadUrl(panelUrl("overview"))
                Toast.makeText(this, "Sesi dibersihkan.", Toast.LENGTH_SHORT).show()
            }
            .show()
    }
}
