package id.my.vist.owner

import android.content.Context
import android.content.Intent
import android.graphics.Color
import android.graphics.Typeface
import android.graphics.drawable.GradientDrawable
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.util.Base64
import android.view.Gravity
import android.view.View
import android.widget.EditText
import android.widget.LinearLayout
import android.widget.ScrollView
import android.widget.TextView
import android.widget.Toast
import androidx.appcompat.app.AlertDialog
import androidx.appcompat.app.AppCompatActivity
import androidx.biometric.BiometricManager
import androidx.biometric.BiometricPrompt
import androidx.core.content.ContextCompat
import androidx.swiperefreshlayout.widget.SwipeRefreshLayout
import com.google.android.material.appbar.MaterialToolbar
import com.google.android.material.bottomnavigation.BottomNavigationView
import com.google.android.material.button.MaterialButton
import com.google.android.material.card.MaterialCardView
import com.google.android.material.textfield.TextInputEditText
import org.json.JSONArray
import org.json.JSONObject
import java.text.NumberFormat
import java.util.Locale
import java.util.concurrent.Executors

class MainActivity : AppCompatActivity() {

    private val io = Executors.newSingleThreadExecutor()
    private val rupiahFmt = NumberFormat.getInstance(Locale("in", "ID"))

    private val cBg = Color.parseColor("#FFFFFF")
    private val cSurfaceAlt = Color.parseColor("#F4F9F9")
    private val cInk = Color.parseColor("#0B1F24")
    private val cMuted = Color.parseColor("#435A60")
    private val cLine = Color.parseColor("#E3EEEE")
    private val cLineStrong = Color.parseColor("#D1E3E3")
    private val cAccent = Color.parseColor("#0F766E")
    private val cAccentSoft = Color.parseColor("#E6F4F2")
    private val cOk = Color.parseColor("#047857")
    private val cOkSoft = Color.parseColor("#E6F7F0")
    private val cSky = Color.parseColor("#0284C7")
    private val cWarn = Color.parseColor("#D97706")
    private val cWarnSoft = Color.parseColor("#FEF3C7")
    private val cDanger = Color.parseColor("#B91C1C")
    private val cDangerSoft = Color.parseColor("#FEF2F2")

    private lateinit var mainContainer: View
    private lateinit var lockOverlay: View
    private lateinit var loginContainer: View
    private lateinit var toolbar: MaterialToolbar
    private lateinit var pillNavRow: LinearLayout
    private lateinit var swipeRefresh: SwipeRefreshLayout
    private lateinit var mainScroll: ScrollView
    private lateinit var contentList: LinearLayout
    private lateinit var bottomNav: BottomNavigationView

    private lateinit var etEmail: TextInputEditText
    private lateinit var etPassword: TextInputEditText
    private lateinit var etTotp: TextInputEditText
    private lateinit var tvLoginError: TextView
    private lateinit var btnLogin: MaterialButton
    private lateinit var btnBioLogin: MaterialButton
    private lateinit var btnUnlockBio: MaterialButton
    private lateinit var btnSwitchToPassword: MaterialButton
    private lateinit var tvLockHint: TextView

    private var activeTab = "overview"
    private var propStatusFilter = "all"
    private var unlocked = false
    private var syncingBottomNav = false
    private var navBadges = JSONObject()
    private var pendingShareUrl: String? = null
    private var pendingShareTitle: String? = null
    private var pendingShareImageB64: String? = null

    private val allTabs = listOf(
        Triple("overview", "Ringkasan", ""),
        Triple("properti", "Properti", "properti"),
        Triple("konten", "Konten (CMS)", "konten"),
        Triple("interaksi", "Interaksi", "interaksi"),
        Triple("analitik", "Statistik", "analitik"),
        Triple("partner", "Partner & AI", "partner"),
        Triple("pengguna", "Pemilik", "pengguna"),
        Triple("laporan", "Laporan", "laporan"),
        Triple("keamanan", "Keamanan", "keamanan"),
        Triple("sistem", "Info Situs", "")
    )

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        setContentView(R.layout.activity_main)

        mainContainer = findViewById(R.id.mainAppContainer)
        lockOverlay = findViewById(R.id.lockOverlay)
        loginContainer = findViewById(R.id.loginContainer)
        toolbar = findViewById(R.id.topAppBar)
        pillNavRow = findViewById(R.id.pillNavRow)
        swipeRefresh = findViewById(R.id.swipeRefresh)
        mainScroll = findViewById(R.id.mainScroll)
        contentList = findViewById(R.id.contentList)
        bottomNav = findViewById(R.id.bottomNav)

        etEmail = findViewById(R.id.etEmail)
        etPassword = findViewById(R.id.etPassword)
        etTotp = findViewById(R.id.etTotp)
        tvLoginError = findViewById(R.id.tvLoginError)
        btnLogin = findViewById(R.id.btnLogin)
        btnBioLogin = findViewById(R.id.btnBioLogin)
        btnUnlockBio = findViewById(R.id.btnUnlockBio)
        btnSwitchToPassword = findViewById(R.id.btnSwitchToPassword)
        tvLockHint = findViewById(R.id.tvLockHint)

        val savedEmail = prefs().getString("last_email", "").orEmpty()
        if (savedEmail.isNotEmpty()) etEmail.setText(savedEmail)

        toolbar.inflateMenu(R.menu.top_menu)
        toolbar.setOnMenuItemClickListener { item ->
            when (item.itemId) {
                R.id.action_refresh -> { loadActiveTab(); true }
                R.id.action_lock -> { lockScreenNow(); true }
                R.id.action_reports -> { switchTab("laporan"); true }
                R.id.action_analytics -> { switchTab("analitik"); true }
                R.id.action_system -> { switchTab("sistem"); true }
                R.id.action_panel_path -> { switchTab("konten"); true }
                R.id.action_logout -> { confirmLogout(); true }
                else -> false
            }
        }

        swipeRefresh.setColorSchemeColors(cAccent)
        swipeRefresh.setOnRefreshListener { loadActiveTab() }

        bottomNav.setOnItemSelectedListener { item ->
            if (syncingBottomNav) return@setOnItemSelectedListener true
            val target = when (item.itemId) {
                R.id.nav_overview -> "overview"
                R.id.nav_properties -> "properti"
                R.id.nav_partner -> "partner"
                R.id.nav_users -> "pengguna"
                R.id.nav_security -> "keamanan"
                else -> "overview"
            }
            switchTab(target)
            true
        }

        btnLogin.setOnClickListener { performLogin() }
        btnBioLogin.setOnClickListener { triggerFingerprintAuth() }
        btnUnlockBio.setOnClickListener { triggerFingerprintAuth() }
        btnSwitchToPassword.setOnClickListener { showLogin() }

        renderPillNav()
        captureShareIntent(intent)

        if (savedToken().isNotEmpty()) {
            showLockAndPromptBio()
        } else {
            showLogin()
        }
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        setIntent(intent)
        if (captureShareIntent(intent) && savedToken().isNotEmpty()) {
            if (unlocked) {
                switchTab("partner")
                openPartnerAddDialog(pendingShareUrl.orEmpty(), pendingShareTitle.orEmpty(), pendingShareImageB64)
                clearPendingShare()
            } else {
                showLockAndPromptBio()
            }
        }
    }

    private fun prefs() = getSharedPreferences("vist_owner_prefs", Context.MODE_PRIVATE)
    private fun savedToken(): String = prefs().getString("native_token", "").orEmpty().trim()

    private fun showLogin() {
        mainContainer.visibility = View.GONE
        lockOverlay.visibility = View.GONE
        loginContainer.visibility = View.VISIBLE
        btnBioLogin.visibility = if (savedToken().isNotEmpty() && isBiometricAvailable()) View.VISIBLE else View.GONE
    }

    private fun lockScreenNow() {
        unlocked = false
        showLockAndPromptBio()
    }

    private fun showLockAndPromptBio() {
        loginContainer.visibility = View.GONE
        mainContainer.visibility = View.GONE
        lockOverlay.visibility = View.VISIBLE
        val adminEmail = prefs().getString("last_email", "").orEmpty()
        tvLockHint.text = if (adminEmail.isNotEmpty()) {
            "Verifikasi sidik jari atau PIN untuk membuka akun $adminEmail."
        } else {
            getString(R.string.locked_sub)
        }
        if (isBiometricAvailable()) {
            triggerFingerprintAuth()
        } else {
            unlocked = true
            enterAppAfterAuth()
        }
    }

    private fun isBiometricAvailable(): Boolean {
        val bm = BiometricManager.from(this)
        val res = bm.canAuthenticate(BiometricManager.Authenticators.BIOMETRIC_WEAK or BiometricManager.Authenticators.DEVICE_CREDENTIAL)
        return res == BiometricManager.BIOMETRIC_SUCCESS
    }

    private fun triggerFingerprintAuth() {
        if (savedToken().isEmpty()) {
            Toast.makeText(this, "Silakan masuk sekali dengan email & sandi untuk mengaktifkan sidik jari.", Toast.LENGTH_LONG).show()
            return
        }
        val prompt = BiometricPrompt(this, ContextCompat.getMainExecutor(this), object : BiometricPrompt.AuthenticationCallback() {
            override fun onAuthenticationSucceeded(result: BiometricPrompt.AuthenticationResult) {
                unlocked = true
                enterAppAfterAuth()
            }
            override fun onAuthenticationError(errorCode: Int, errString: CharSequence) {
                Toast.makeText(this@MainActivity, "Verifikasi sidik jari diperlukan untuk masuk.", Toast.LENGTH_SHORT).show()
            }
            override fun onAuthenticationFailed() {
                Toast.makeText(this@MainActivity, "Sidik jari tidak dikenali. Coba lagi.", Toast.LENGTH_SHORT).show()
            }
        })
        val info = BiometricPrompt.PromptInfo.Builder()
            .setTitle("Masuk VIST Owner")
            .setSubtitle("Tempelkan sidik jari atau masukkan PIN perangkat")
            .setAllowedAuthenticators(BiometricManager.Authenticators.BIOMETRIC_WEAK or BiometricManager.Authenticators.DEVICE_CREDENTIAL)
            .build()
        prompt.authenticate(info)
    }

    private fun enterAppAfterAuth() {
        loginContainer.visibility = View.GONE
        lockOverlay.visibility = View.GONE
        mainContainer.visibility = View.VISIBLE
        VistOwnerWidgetProvider.requestRefresh(applicationContext)
        if (pendingShareUrl != null || pendingShareImageB64 != null) {
            switchTab("partner")
            openPartnerAddDialog(pendingShareUrl.orEmpty(), pendingShareTitle.orEmpty(), pendingShareImageB64)
            clearPendingShare()
        } else {
            loadActiveTab()
        }
    }

    private fun switchTab(tab: String) {
        activeTab = tab
        renderPillNav()
        syncingBottomNav = true
        val bottomId = when (tab) {
            "overview" -> R.id.nav_overview
            "properti" -> R.id.nav_properties
            "partner" -> R.id.nav_partner
            "pengguna" -> R.id.nav_users
            "keamanan" -> R.id.nav_security
            else -> -1
        }
        if (bottomId != -1) bottomNav.selectedItemId = bottomId
        syncingBottomNav = false
        mainScroll.smoothScrollTo(0, 0)
        loadActiveTab()
    }

    private fun renderPillNav() {
        pillNavRow.removeAllViews()
        for ((key, label, badgeKey) in allTabs) {
            val isActive = key == activeTab
            val pill = LinearLayout(this).apply {
                orientation = LinearLayout.HORIZONTAL
                gravity = Gravity.CENTER_VERTICAL
                setPadding(dp(12), dp(7), dp(12), dp(7))
                background = GradientDrawable().apply {
                    cornerRadius = dp(12).toFloat()
                    setColor(if (isActive) cInk else cSurfaceAlt)
                    setStroke(dp(1), if (isActive) cInk else cLine)
                }
                layoutParams = LinearLayout.LayoutParams(
                    LinearLayout.LayoutParams.WRAP_CONTENT,
                    LinearLayout.LayoutParams.WRAP_CONTENT
                ).apply { marginEnd = dp(7) }
                setOnClickListener { switchTab(key) }
            }
            pill.addView(TextView(this).apply {
                text = label
                textSize = 12.5f
                setTypeface(null, Typeface.BOLD)
                letterSpacing = -0.01f
                setTextColor(if (isActive) cBg else cMuted)
            })
            if (badgeKey.isNotEmpty() && navBadges.has(badgeKey)) {
                val cnt = navBadges.optInt(badgeKey, 0)
                val badge = TextView(this).apply {
                    text = cnt.toString()
                    textSize = 10.5f
                    setTypeface(null, Typeface.BOLD)
                    fontFeatureSettings = "tnum"
                    setTextColor(if (isActive) cBg else cAccent)
                    setPadding(dp(6), dp(1), dp(6), dp(1))
                    background = GradientDrawable().apply {
                        cornerRadius = dp(99).toFloat()
                        setColor(if (isActive) Color.parseColor("#33FFFFFF") else cAccentSoft)
                    }
                    layoutParams = LinearLayout.LayoutParams(
                        LinearLayout.LayoutParams.WRAP_CONTENT,
                        LinearLayout.LayoutParams.WRAP_CONTENT
                    ).apply { marginStart = dp(6) }
                }
                pill.addView(badge)
            }
            pillNavRow.addView(pill)
        }
    }

    private fun performLogin() {
        val email = etEmail.text?.toString().orEmpty().trim()
        val pass = etPassword.text?.toString().orEmpty()
        val totp = etTotp.text?.toString().orEmpty().trim()
        if (email.isEmpty() || pass.isEmpty()) {
            tvLoginError.text = "Email dan kata sandi wajib diisi."
            tvLoginError.visibility = View.VISIBLE
            return
        }
        tvLoginError.visibility = View.GONE
        btnLogin.isEnabled = false
        btnLogin.text = "Memeriksa..."

        io.execute {
            val body = JSONObject().apply {
                put("email", email)
                put("password", pass)
                put("totp", totp)
                put("device", "${Build.MANUFACTURER} ${Build.MODEL}")
            }
            val res = VistApiClient.post("login", body)
            runOnUiThread {
                btnLogin.isEnabled = true
                btnLogin.text = "Masuk ke VIST Owner"
                if (res.ok) {
                    val tok = res.json.optString("token", "")
                    val wTok = res.json.optString("widget_token", "")
                    prefs().edit()
                        .putString("native_token", tok)
                        .putString("widget_token", wTok)
                        .putString("last_email", email)
                        .apply()
                    unlocked = true
                    etPassword.setText("")
                    etTotp.setText("")
                    enterAppAfterAuth()
                } else {
                    tvLoginError.text = res.error
                    tvLoginError.visibility = View.VISIBLE
                }
            }
        }
    }

    private fun confirmLogout() {
        AlertDialog.Builder(this)
            .setTitle("Keluar dari VIST Owner?")
            .setMessage("Sesi sidik jari dan sinkronisasi widget akan dihentikan.")
            .setPositiveButton("Keluar") { _, _ ->
                val tok = savedToken()
                io.execute {
                    if (tok.isNotEmpty()) VistApiClient.post("logout", JSONObject(), tok)
                    prefs().edit().remove("native_token").remove("widget_token").apply()
                    runOnUiThread {
                        unlocked = false
                        VistOwnerWidgetProvider.requestRefresh(applicationContext)
                        showLogin()
                    }
                }
            }
            .setNegativeButton("Batal", null)
            .show()
    }

    private fun loadActiveTab() {
        val tok = savedToken()
        if (tok.isEmpty()) { showLogin(); return }
        swipeRefresh.isRefreshing = true
        val apiAction = when (activeTab) {
            "properti" -> "properties"
            "konten" -> "konten"
            "interaksi" -> "interactions"
            "analitik" -> "analitik"
            "partner" -> "partners"
            "pengguna" -> "pengguna"
            "laporan" -> "laporan"
            "keamanan" -> "security"
            "sistem" -> "sistem"
            else -> "dashboard"
        }
        io.execute {
            val res = VistApiClient.get(apiAction, tok)
            runOnUiThread {
                swipeRefresh.isRefreshing = false
                if (res.code == 401) {
                    prefs().edit().remove("native_token").apply()
                    unlocked = false
                    Toast.makeText(this, "Sesi berakhir, silakan login ulang.", Toast.LENGTH_LONG).show()
                    showLogin()
                    return@runOnUiThread
                }
                if (!res.ok) {
                    Toast.makeText(this, res.error, Toast.LENGTH_SHORT).show()
                    return@runOnUiThread
                }
                res.json.optJSONObject("badges")?.let {
                    navBadges = it
                    renderPillNav()
                }
                contentList.removeAllViews()
                when (activeTab) {
                    "overview" -> renderDashboard(res.json)
                    "properti" -> renderProperties(res.json.optJSONArray("items") ?: JSONArray())
                    "konten" -> renderKonten(res.json)
                    "interaksi" -> renderInteractions(res.json)
                    "analitik" -> renderAnalitik(res.json)
                    "partner" -> renderPartners(res.json.optJSONArray("items") ?: JSONArray())
                    "pengguna" -> renderPengguna(res.json.optJSONArray("items") ?: JSONArray())
                    "laporan" -> renderLaporan(res.json)
                    "keamanan" -> renderSecurity(res.json)
                    "sistem" -> renderSistem(res.json.optJSONObject("system") ?: JSONObject())
                }
            }
        }
    }

    private fun renderDashboard(data: JSONObject) {
        val stats = data.optJSONObject("stats") ?: JSONObject()
        val upd = data.optString("updated_at", "")
        toolbar.subtitle = "Panel Pemilik · Live $upd"

        addPageHeader(
            "Ringkasan Eksekutif",
            "Pantauan ringkas kinerja hunian, kunjungan wisatawan, pesan WhatsApp, dan perlindungan situs."
        )

        val row1 = LinearLayout(this).apply { orientation = LinearLayout.HORIZONTAL }
        row1.addView(kpiTile("Kunjungan 24j", stats.optInt("views_24h").toString(), "Interaksi: ${stats.optInt("interactions_24h")}", cAccent), weightParams(1f, 8))
        row1.addView(kpiTile("Properti Tayang", stats.optInt("published_props").toString(), "Pending: ${stats.optInt("pending_props")} · Total: ${stats.optInt("total_props")}", cOk), weightParams(1f, 0))
        contentList.addView(row1)

        val row2 = LinearLayout(this).apply { orientation = LinearLayout.HORIZONTAL }
        row2.addView(kpiTile("Klik WhatsApp", stats.optInt("total_wa").toString(), "Total Tayangan: ${stats.optInt("total_views")}", cSky), weightParams(1f, 8))
        row2.addView(kpiTile("Partner & Klik", stats.optInt("partner_clicks").toString(), "Aktif: ${stats.optInt("active_partners")} kartu", cInk), weightParams(1f, 0))
        contentList.addView(row2)

        val row3 = LinearLayout(this).apply { orientation = LinearLayout.HORIZONTAL }
        row3.addView(kpiTile("Moderasi", stats.optInt("pending_props").toString(), "Menunggu review", cWarn), weightParams(1f, 8))
        row3.addView(kpiTile("Blokir WAF 24j", stats.optInt("waf_blocks_24h").toString(), "Perlindungan aktif", cDanger), weightParams(1f, 0))
        contentList.addView(row3)

        val spark = data.optJSONArray("spark7") ?: JSONArray()
        if (spark.length() > 0) {
            val spCard = makePanel()
            addPanelTitle(spCard, "Tren Aktivitas Pengunjung (7 Hari)", "Total interaksi & tayangan harian")
            var maxV = 1
            for (i in 0 until spark.length()) {
                val c = spark.getJSONObject(i).optInt("count", 0)
                if (c > maxV) maxV = c
            }
            val barGrid = LinearLayout(this).apply {
                orientation = LinearLayout.HORIZONTAL
                gravity = Gravity.BOTTOM
                layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, dp(115)).apply { topMargin = dp(8) }
            }
            for (i in 0 until spark.length()) {
                val item = spark.getJSONObject(i)
                val cnt = item.optInt("count", 0)
                val col = LinearLayout(this).apply {
                    orientation = LinearLayout.VERTICAL
                    gravity = Gravity.BOTTOM or Gravity.CENTER_HORIZONTAL
                    layoutParams = LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.MATCH_PARENT, 1f)
                }
                col.addView(TextView(this).apply {
                    text = cnt.toString()
                    textSize = 10f
                    setTypeface(null, Typeface.BOLD)
                    fontFeatureSettings = "tnum"
                    setTextColor(cMuted)
                })
                val hDp = (8 + (cnt.toFloat() / maxV.toFloat()) * 68f).toInt()
                col.addView(View(this).apply {
                    background = GradientDrawable().apply {
                        cornerRadii = floatArrayOf(dp(7).toFloat(), dp(7).toFloat(), dp(7).toFloat(), dp(7).toFloat(), dp(3).toFloat(), dp(3).toFloat(), dp(3).toFloat(), dp(3).toFloat())
                        setColor(if (cnt > 0) cAccent else cLine)
                    }
                    layoutParams = LinearLayout.LayoutParams(dp(24), dp(hDp)).apply {
                        topMargin = dp(3)
                        bottomMargin = dp(4)
                    }
                })
                col.addView(TextView(this).apply {
                    text = item.optString("label")
                    textSize = 10f
                    setTextColor(cMuted)
                })
                barGrid.addView(col)
            }
            spCard.addView(barGrid)
        }

        val cats = data.optJSONArray("categories") ?: JSONArray()
        val catCard = makePanel()
        addPanelTitle(catCard, "Komposisi Kategori & Konversi", "Distribusi iklan aktif per kategori")
        if (cats.length() == 0) {
            addText(catCard, "Belum ada iklan properti terdaftar.", 12.5f, false, cMuted)
        } else {
            val totalCat = maxOf(1, stats.optInt("total_props", 1))
            for (i in 0 until cats.length()) {
                val ct = cats.getJSONObject(i)
                val cnt = ct.optInt("total", 0)
                addProgressBarRow(
                    catCard,
                    ct.optString("category").replaceFirstChar { it.uppercase() },
                    "$cnt unit · ${ct.optInt("wa_clicks")} WA",
                    cnt.toFloat() / totalCat.toFloat(),
                    if (i % 2 == 0) cAccent else cOk
                )
            }
        }

        val topProps = data.optJSONArray("top_props") ?: JSONArray()
        if (topProps.length() > 0) {
            val tpCard = makePanel()
            addPanelTitle(tpCard, "Top 5 Properti Konversi Tertinggi", "Berdasarkan klik WhatsApp & tayangan")
            for (i in 0 until topProps.length()) {
                val p = topProps.getJSONObject(i)
                addText(tpCard, "${i + 1}. ${p.optString("title")}", 13.5f, true, cInk)
                addText(tpCard, "${p.optString("city")} · ${p.optInt("views_count")} tayangan · ${p.optInt("wa_clicks")} klik WA", 11.5f, false, cMuted)
                if (i < topProps.length() - 1) addDivider(tpCard)
            }
        }

        val recCard = makePanel()
        addPanelTitle(recCard, "Aktivitas Pengunjung Terbaru", "Pantauan interaksi langsung")
        val recent = data.optJSONArray("recent") ?: JSONArray()
        if (recent.length() == 0) {
            addText(recCard, "Belum ada aktivitas baru.", 12.5f, false, cMuted)
        } else {
            for (i in 0 until recent.length()) {
                val r = recent.getJSONObject(i)
                addText(recCard, "${r.optString("event_type").uppercase()} · ${r.optString("actor_name").ifEmpty { "Pengunjung" }}", 12.5f, true, cInk)
                val note = r.optString("note")
                addText(recCard, if (note.isNotEmpty()) "${r.optString("card_key")} — $note" else r.optString("card_key"), 12f, false, cMuted)
                addText(recCard, r.optString("created_at"), 10.5f, false, cMuted)
                if (i < recent.length() - 1) addDivider(recCard)
            }
        }
    }

    private fun renderProperties(items: JSONArray) {
        toolbar.subtitle = "Moderasi & Monetisasi (${items.length()})"
        addPageHeader(
            "Moderasi & Monetisasi Properti",
            "Kelola status tayang, lencana Verified, slot Unggulan, dan penghapusan iklan."
        )

        val filterRow = LinearLayout(this).apply {
            orientation = LinearLayout.HORIZONTAL
            layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT).apply { bottomMargin = dp(10) }
        }
        for ((fk, fl) in listOf("all" to "Semua", "pending" to "Pending", "published" to "Tayang", "rejected" to "Ditolak")) {
            val active = propStatusFilter == fk
            filterRow.addView(TextView(this).apply {
                text = fl
                textSize = 12f
                setTypeface(null, Typeface.BOLD)
                setTextColor(if (active) cBg else cMuted)
                setPadding(dp(12), dp(6), dp(12), dp(6))
                background = GradientDrawable().apply {
                    cornerRadius = dp(99).toFloat()
                    setColor(if (active) cInk else cBg)
                    setStroke(dp(1), if (active) cInk else cLine)
                }
                layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.WRAP_CONTENT, LinearLayout.LayoutParams.WRAP_CONTENT).apply { marginEnd = dp(6) }
                setOnClickListener { propStatusFilter = fk; contentList.removeAllViews(); renderProperties(items) }
            })
        }
        contentList.addView(filterRow)

        var shown = 0
        for (i in 0 until items.length()) {
            val p = items.getJSONObject(i)
            val st = p.optString("status")
            if (propStatusFilter != "all" && st != propStatusFilter) continue
            shown++
            val pid = p.optInt("id")
            val verified = p.optInt("is_verified") == 1
            val featured = p.optInt("is_featured") == 1
            val c = makePanel()
            val stCol = when (st) { "published" -> cOk; "pending" -> cWarn; else -> cDanger }
            val badges = buildString {
                append(st.uppercase())
                append(" · ").append(p.optString("category").uppercase())
                append(" · ").append(p.optString("city"))
                if (verified) append(" · ✓ VERIFIED")
                if (featured) append(" · ★ UNGGULAN")
            }
            addText(c, badges, 11f, true, stCol)
            addText(c, p.optString("title"), 15f, true, cInk)
            addText(c, "Rp ${rupiahFmt.format(p.optLong("price_amount"))} / ${p.optString("price_unit")} · ${p.optInt("views_count")} views · ${p.optInt("wa_clicks")} WA", 12f, false, cMuted)

            val row1 = LinearLayout(this).apply { orientation = LinearLayout.HORIZONTAL; setPadding(0, dp(8), 0, 0) }
            if (st != "published") row1.addView(actionBtn("Tayangkan", cAccent) { mutateProp(pid, "published") })
            if (st != "rejected") row1.addView(actionBtn("Tolak", cWarn) { mutateProp(pid, "rejected") })
            row1.addView(actionBtn("Hapus", cDanger) { mutateProp(pid, "delete") })
            c.addView(row1)

            val row2 = LinearLayout(this).apply { orientation = LinearLayout.HORIZONTAL; setPadding(0, dp(4), 0, 0) }
            row2.addView(actionBtn(if (verified) "Cabut Verified" else "✓ Verified", cOk) { mutateProp(pid, "toggle_verified") })
            row2.addView(actionBtn(if (featured) "Cabut Unggulan" else "★ Unggulan", cSky) { mutateProp(pid, "toggle_featured") })
            c.addView(row2)
        }
        if (shown == 0) addEmptyNote("Belum ada iklan properti pada filter ini.")
    }

    private fun mutateProp(id: Int, mode: String) {
        io.execute {
            val res = VistApiClient.post("property_status", JSONObject().apply { put("id", id); put("mode", mode) }, savedToken())
            runOnUiThread {
                Toast.makeText(this, if (res.ok) "Status properti diperbarui." else res.error, Toast.LENGTH_SHORT).show()
                if (res.ok) loadActiveTab()
            }
        }
    }

    private fun renderKonten(data: JSONObject) {
        toolbar.subtitle = "Kelola Konten Situs (CMS)"
        addPageHeader(
            "Kelola Konten Situs (CMS)",
            "Ubah gaya kartu artistik, tema hari raya semua agama, dan kelola konten beranda langsung dari HP."
        )

        val ui = data.optJSONObject("ui_settings") ?: JSONObject()
        val curStyle = ui.optString("card_style", "auto-daily")
        val gpsOn = (ui.opt("live_gps_enabled")?.toString() ?: "1") !in listOf("0", "false")
        val styles = data.optJSONArray("card_styles") ?: JSONArray()

        val stylePanel = makePanel()
        addPanelTitle(stylePanel, "Gaya Kartu Artistik & Wisata Live GPS", "Aktif sekarang: $curStyle · GPS Wisata: ${if (gpsOn) "Aktif" else "Nonaktif"}")
        val btnPickStyle = primaryPillBtn("Pilih Gaya Kartu (${styles.length()} Tema)") {
            val labels = Array(styles.length() + 1) { idx ->
                if (idx == 0) "Otomatis Harian (24 Tema Bergantian)"
                else styles.getJSONObject(idx - 1).optString("label")
            }
            val keys = Array(styles.length() + 1) { idx ->
                if (idx == 0) "auto-daily" else styles.getJSONObject(idx - 1).optString("key")
            }
            AlertDialog.Builder(this)
                .setTitle("Pilih Gaya Kartu Situs")
                .setItems(labels) { _, which ->
                    io.execute {
                        val r = VistApiClient.post("cms_save_style", JSONObject().put("card_style", keys[which]).put("live_gps_enabled", gpsOn), savedToken())
                        runOnUiThread {
                            Toast.makeText(this, if (r.ok) "Gaya kartu diperbarui!" else r.error, Toast.LENGTH_SHORT).show()
                            if (r.ok) loadActiveTab()
                        }
                    }
                }.show()
        }
        stylePanel.addView(btnPickStyle)

        val holActive = data.optString("holiday_active", "none")
        val hols = data.optJSONArray("holiday_themes") ?: JSONArray()
        val holPanel = makePanel()
        addPanelTitle(holPanel, "Tema Hari Libur & Hari Raya Semua Agama", "Status saat ini: $holActive")
        holPanel.addView(primaryPillBtn("Atur Tema Hari Raya") {
            val labels = Array(hols.length() + 1) { idx ->
                if (idx == 0) "Nonaktif (Kembali ke Gaya Reguler)" else hols.getJSONObject(idx - 1).optString("label")
            }
            val keys = Array(hols.length() + 1) { idx ->
                if (idx == 0) "none" else hols.getJSONObject(idx - 1).optString("key")
            }
            AlertDialog.Builder(this)
                .setTitle("Tema Hari Libur & Hari Raya")
                .setItems(labels) { _, which ->
                    io.execute {
                        val r = VistApiClient.post("cms_save_holiday", JSONObject().put("holiday_card_theme", keys[which]), savedToken())
                        runOnUiThread {
                            Toast.makeText(this, if (r.ok) "Tema hari raya diperbarui!" else r.error, Toast.LENGTH_SHORT).show()
                            if (r.ok) loadActiveTab()
                        }
                    }
                }.show()
        })

        contentList.addView(primaryPillBtn("+ Tambah Konten CMS Baru") { openCmsAddDialog() }.apply {
            layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT).apply { bottomMargin = dp(12) }
        })

        val items = data.optJSONArray("items") ?: JSONArray()
        if (items.length() == 0) {
            addEmptyNote("Belum ada konten kustom. Situs menampilkan konten bawaan VIST.")
        } else {
            for (i in 0 until items.length()) {
                val it = items.getJSONObject(i)
                val cid = it.optInt("id")
                val st = it.optString("status", "published")
                val c = makePanel()
                addText(c, "${st.uppercase()} · ${it.optString("section_type")}", 11f, true, if (st == "published") cOk else cMuted)
                addText(c, it.optString("title"), 14.5f, true, cInk)
                if (it.optString("subtitle").isNotEmpty()) addText(c, it.optString("subtitle"), 12f, false, cMuted)
                val row = LinearLayout(this).apply { orientation = LinearLayout.HORIZONTAL; setPadding(0, dp(8), 0, 0) }
                row.addView(actionBtn(if (st == "published") "Arsipkan" else "Tayangkan", cSky) {
                    io.execute {
                        val r = VistApiClient.post("cms_toggle", JSONObject().put("id", cid), savedToken())
                        runOnUiThread { if (r.ok) loadActiveTab() else Toast.makeText(this, r.error, Toast.LENGTH_SHORT).show() }
                    }
                })
                row.addView(actionBtn("Hapus", cDanger) {
                    io.execute {
                        val r = VistApiClient.post("cms_delete", JSONObject().put("id", cid), savedToken())
                        runOnUiThread { if (r.ok) loadActiveTab() else Toast.makeText(this, r.error, Toast.LENGTH_SHORT).show() }
                    }
                })
                c.addView(row)
            }
        }
    }

    private fun openCmsAddDialog() {
        val box = LinearLayout(this).apply { orientation = LinearLayout.VERTICAL; setPadding(dp(18), dp(12), dp(18), dp(8)) }
        val etSec = EditText(this).apply { hint = "Section (destinasi/pengumuman/wastra/slide)"; setText("pengumuman") }
        val etTitle = EditText(this).apply { hint = "Judul Konten" }
        val etSub = EditText(this).apply { hint = "Subjudul / Ringkasan" }
        val etBody = EditText(this).apply { hint = "Isi Konten" }
        box.addView(etSec); box.addView(etTitle); box.addView(etSub); box.addView(etBody)
        AlertDialog.Builder(this)
            .setTitle("Tambah Konten CMS")
            .setView(box)
            .setPositiveButton("Simpan") { _, _ ->
                val payload = JSONObject().apply {
                    put("section_type", etSec.text.toString().trim())
                    put("title", etTitle.text.toString().trim())
                    put("subtitle", etSub.text.toString().trim())
                    put("body", etBody.text.toString().trim())
                    put("status", "published")
                }
                io.execute {
                    val r = VistApiClient.post("cms_save", payload, savedToken())
                    runOnUiThread {
                        Toast.makeText(this, if (r.ok) "Konten CMS disimpan!" else r.error, Toast.LENGTH_LONG).show()
                        if (r.ok) loadActiveTab()
                    }
                }
            }
            .setNegativeButton("Batal", null)
            .show()
    }

    private fun renderInteractions(data: JSONObject) {
        val st = data.optJSONObject("stats") ?: JSONObject()
        val items = data.optJSONArray("items") ?: JSONArray()
        toolbar.subtitle = "Interaksi & Komentar (${items.length()})"
        addPageHeader("Pantauan Interaksi & Komentar", "Moderasi komentar pengunjung, blokir spammer, dan pantau kartu terpopuler.")

        val r1 = LinearLayout(this).apply { orientation = LinearLayout.HORIZONTAL }
        r1.addView(kpiTile("Total Suka", st.optInt("likes").toString(), "Kartu disukai", cAccent), weightParams(1f, 8))
        r1.addView(kpiTile("Komentar", st.optInt("comments").toString(), "Aktif di situs", cOk), weightParams(1f, 0))
        contentList.addView(r1)

        val r2 = LinearLayout(this).apply { orientation = LinearLayout.HORIZONTAL }
        r2.addView(kpiTile("Bagikan", st.optInt("shares").toString(), "Share sosial", cSky), weightParams(1f, 8))
        r2.addView(kpiTile("Tanya Bot", st.optInt("bot_asks").toString(), "Asisten VIST", cInk), weightParams(1f, 0))
        contentList.addView(r2)

        val topCards = data.optJSONArray("top_cards") ?: JSONArray()
        if (topCards.length() > 0) {
            val tc = makePanel()
            addPanelTitle(tc, "Kartu Paling Ramai Interaksi", "Berdasarkan total aktivitas")
            for (i in 0 until topCards.length()) {
                val x = topCards.getJSONObject(i)
                addText(tc, "${i + 1}. ${x.optString("card_key")} — ${x.optInt("total")} interaksi", 12.5f, i == 0, if (i == 0) cAccent else cInk)
            }
        }

        if (items.length() == 0) {
            addEmptyNote("Belum ada komentar pengunjung.")
        } else {
            for (i in 0 until items.length()) {
                val cm = items.getJSONObject(i)
                val cid = cm.optInt("id")
                val c = makePanel()
                addText(c, "${cm.optString("author_name")} · ${cm.optString("card_key")}", 12f, true, cAccent)
                addText(c, cm.optString("body"), 14f, false, cInk)
                addText(c, "${cm.optString("ip_address")} · ${cm.optString("created_at")}", 11f, false, cMuted)
                val row = LinearLayout(this).apply { orientation = LinearLayout.HORIZONTAL; setPadding(0, dp(8), 0, 0) }
                row.addView(actionBtn("Hapus", cWarn) { mutateComment(cid, "comment_delete") })
                row.addView(actionBtn("Hapus + Ban IP", cDanger) { mutateComment(cid, "comment_delete_ban") })
                c.addView(row)
            }
        }
    }

    private fun mutateComment(cid: Int, act: String) {
        io.execute {
            val r = VistApiClient.post(act, JSONObject().put("id", cid), savedToken())
            runOnUiThread {
                Toast.makeText(this, if (r.ok) "Komentar ditindak." else r.error, Toast.LENGTH_SHORT).show()
                if (r.ok) loadActiveTab()
            }
        }
    }

    private fun renderAnalitik(data: JSONObject) {
        toolbar.subtitle = "Statistik & Destinasi"
        addPageHeader("Statistik & Destinasi", "Pantauan popularitas kota, tayangan properti, dan daftar lokasi terdaftar.")

        val r1 = LinearLayout(this).apply { orientation = LinearLayout.HORIZONTAL }
        r1.addView(kpiTile("Total Tayangan", data.optInt("total_views").toString(), "Semua properti", cAccent), weightParams(1f, 8))
        r1.addView(kpiTile("Destinasi", data.optInt("total_locations").toString(), "Lokasi aktif", cOk), weightParams(1f, 0))
        contentList.addView(r1)

        val topCities = data.optJSONArray("top_cities") ?: JSONArray()
        val cityPanel = makePanel()
        addPanelTitle(cityPanel, "Top 6 Kota Berdasarkan Tayangan", "Performa kunjungan per kota")
        if (topCities.length() == 0) {
            addText(cityPanel, "Belum ada data tayangan kota.", 12.5f, false, cMuted)
        } else {
            var maxV = 1
            for (i in 0 until topCities.length()) maxV = maxOf(maxV, topCities.getJSONObject(i).optInt("views", 0))
            for (i in 0 until topCities.length()) {
                val tc = topCities.getJSONObject(i)
                addProgressBarRow(
                    cityPanel,
                    "${tc.optString("city")}, ${tc.optString("province")}",
                    "${tc.optInt("views")} views · ${tc.optInt("props")} unit",
                    tc.optInt("views").toFloat() / maxV.toFloat(),
                    cAccent
                )
            }
        }

        contentList.addView(primaryPillBtn("+ Tambah Destinasi Baru") { openAddLocationDialog() }.apply {
            layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT).apply { bottomMargin = dp(12) }
        })

        val locs = data.optJSONArray("locations") ?: JSONArray()
        val locPanel = makePanel()
        addPanelTitle(locPanel, "Daftar Destinasi Terdaftar (${locs.length()})", "Lokasi yang muncul di pencarian")
        for (i in 0 until locs.length()) {
            val l = locs.getJSONObject(i)
            addText(locPanel, "${l.optString("city")} — ${l.optString("landmark")}", 13f, true, cInk)
            addText(locPanel, l.optString("province"), 11.5f, false, cMuted)
            if (i < locs.length() - 1) addDivider(locPanel)
        }
    }

    private fun openAddLocationDialog() {
        val box = LinearLayout(this).apply { orientation = LinearLayout.VERTICAL; setPadding(dp(18), dp(12), dp(18), dp(8)) }
        val etProv = EditText(this).apply { hint = "Provinsi (mis. DI Yogyakarta)" }
        val etCity = EditText(this).apply { hint = "Kota/Kabupaten (mis. Sleman)" }
        val etLand = EditText(this).apply { hint = "Landmark / Area (mis. Desa Wisata Pancoh)" }
        box.addView(etProv); box.addView(etCity); box.addView(etLand)
        AlertDialog.Builder(this)
            .setTitle("Tambah Destinasi Baru")
            .setView(box)
            .setPositiveButton("Simpan") { _, _ ->
                val payload = JSONObject().apply {
                    put("province", etProv.text.toString().trim())
                    put("city", etCity.text.toString().trim())
                    put("landmark", etLand.text.toString().trim())
                }
                io.execute {
                    val r = VistApiClient.post("location_add", payload, savedToken())
                    runOnUiThread {
                        Toast.makeText(this, if (r.ok) "Destinasi ditambahkan!" else r.error, Toast.LENGTH_SHORT).show()
                        if (r.ok) loadActiveTab()
                    }
                }
            }
            .setNegativeButton("Batal", null)
            .show()
    }

    private fun renderPartners(items: JSONArray) {
        toolbar.subtitle = "Partner & Gemini AI (${items.length()})"
        addPageHeader(
            "Partner Perjalanan & Asisten Gemini AI",
            "Kelola kartu partner Blibli, Shopee, tiket.com, dan lengkapi teks otomatis dengan Gemini AI."
        )
        contentList.addView(primaryPillBtn("+ Tambah Kartu Partner + Gemini AI") {
            openPartnerAddDialog("", "", null)
        }.apply {
            layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT).apply { bottomMargin = dp(12) }
        })

        if (items.length() == 0) {
            addEmptyNote("Belum ada kartu partner. Ketuk tombol di atas atau share langsung dari marketplace.")
            return
        }
        for (i in 0 until items.length()) {
            val a = items.getJSONObject(i)
            val id = a.optInt("id")
            val active = a.optInt("is_active") == 1
            val c = makePanel()
            addText(c, "${if (active) "AKTIF" else "NONAKTIF"} · ${a.optString("partner_name")} · ${a.optString("category")}", 11f, true, if (active) cAccent else cMuted)
            addText(c, a.optString("title"), 15f, true, cInk)
            if (a.optString("subtitle").isNotEmpty()) addText(c, a.optString("subtitle"), 12.5f, false, cMuted)
            addText(c, "${a.optInt("clicks_count")} klik · ${a.optString("affiliate_url").take(58)}", 11.5f, false, cMuted)
            val row = LinearLayout(this).apply { orientation = LinearLayout.HORIZONTAL; setPadding(0, dp(8), 0, 0) }
            row.addView(actionBtn(if (active) "Nonaktifkan" else "Aktifkan", cSky) {
                io.execute {
                    val r = VistApiClient.post("partner_toggle", JSONObject().put("id", id), savedToken())
                    runOnUiThread { if (r.ok) loadActiveTab() else Toast.makeText(this, r.error, Toast.LENGTH_SHORT).show() }
                }
            })
            row.addView(actionBtn("Hapus", cDanger) {
                io.execute {
                    val r = VistApiClient.post("partner_delete", JSONObject().put("id", id), savedToken())
                    runOnUiThread { if (r.ok) loadActiveTab() else Toast.makeText(this, r.error, Toast.LENGTH_SHORT).show() }
                }
            })
            c.addView(row)
        }
    }

    private fun openPartnerAddDialog(prefillUrl: String, prefillTitle: String, photoB64: String?) {
        val scroll = ScrollView(this)
        val box = LinearLayout(this).apply { orientation = LinearLayout.VERTICAL; setPadding(dp(18), dp(12), dp(18), dp(8)) }
        val etUrl = EditText(this).apply { hint = "Tautan HTTPS Partner"; setText(prefillUrl) }
        val etName = EditText(this).apply { hint = "Nama Partner (mis. Blibli Tiket)"; setText(detectPartnerName(prefillUrl)) }
        val etCat = EditText(this).apply { hint = "Kategori (pesawat/hotel/bus/keperluan-hunian/oleh-oleh)"; setText("pesawat") }
        val etTitle = EditText(this).apply { hint = "Judul Penawaran"; setText(prefillTitle) }
        val etSub = EditText(this).apply { hint = "Subjudul / Deskripsi Singkat" }
        val etCity = EditText(this).apply { hint = "Kota Target (opsional)" }
        val tvAiStatus = TextView(this).apply { textSize = 12f; setTextColor(cAccent); setPadding(0, dp(4), 0, dp(4)) }

        val btnAi = primaryPillBtn("✨ Lengkapi Teks Otomatis (Gemini AI)") {
            val u = etUrl.text.toString().trim()
            if (u.isEmpty()) {
                tvAiStatus.text = "Tempel tautan HTTPS dulu."
                return@primaryPillBtn
            }
            tvAiStatus.text = "Menyusun teks otomatis dengan Gemini AI..."
            io.execute {
                val r = VistApiClient.post("partner_ai_fill", JSONObject().apply {
                    put("affiliate_url", u)
                    put("partner_name", etName.text.toString().trim())
                    put("category", etCat.text.toString().trim())
                    put("hint", etTitle.text.toString().trim())
                }, savedToken())
                runOnUiThread {
                    if (r.ok) {
                        if (r.json.optString("partner_name").isNotEmpty()) etName.setText(r.json.optString("partner_name"))
                        if (r.json.optString("category").isNotEmpty()) etCat.setText(r.json.optString("category"))
                        if (r.json.optString("title").isNotEmpty()) etTitle.setText(r.json.optString("title"))
                        if (r.json.optString("subtitle").isNotEmpty()) etSub.setText(r.json.optString("subtitle"))
                        tvAiStatus.text = "✓ Teks berhasil dilengkapi Gemini AI."
                    } else {
                        tvAiStatus.text = r.error
                    }
                }
            }
        }

        box.addView(etUrl)
        box.addView(btnAi)
        box.addView(tvAiStatus)
        box.addView(etName)
        box.addView(etCat)
        box.addView(etTitle)
        box.addView(etSub)
        box.addView(etCity)
        if (!photoB64.isNullOrEmpty()) {
            box.addView(TextView(this).apply {
                text = "✓ Foto dari share marketplace siap diunggah"
                setTextColor(cOk)
                textSize = 12f
                setPadding(0, dp(6), 0, 0)
            })
        }
        scroll.addView(box)

        AlertDialog.Builder(this)
            .setTitle("Simpan Partner ke VIST")
            .setView(scroll)
            .setPositiveButton("Simpan") { _, _ ->
                val payload = JSONObject().apply {
                    put("partner_name", etName.text.toString().trim())
                    put("category", etCat.text.toString().trim())
                    put("title", etTitle.text.toString().trim())
                    put("subtitle", etSub.text.toString().trim())
                    put("target_city", etCity.text.toString().trim())
                    put("affiliate_url", etUrl.text.toString().trim())
                    if (!photoB64.isNullOrEmpty()) put("image_base64", photoB64)
                }
                io.execute {
                    val r = VistApiClient.post("partner_save", payload, savedToken())
                    runOnUiThread {
                        Toast.makeText(this, if (r.ok) "Partner berhasil ditambahkan!" else r.error, Toast.LENGTH_LONG).show()
                        if (r.ok) loadActiveTab()
                    }
                }
            }
            .setNegativeButton("Batal", null)
            .show()
    }

    private fun renderPengguna(items: JSONArray) {
        toolbar.subtitle = "Pemilik Properti (${items.length()})"
        addPageHeader("Daftar Pemilik Properti", "Kelola akun terdaftar, jumlah properti, dan status 2FA.")
        if (items.length() == 0) {
            addEmptyNote("Belum ada pengguna terdaftar.")
            return
        }
        for (i in 0 until items.length()) {
            val u = items.getJSONObject(i)
            val uid = u.optInt("id")
            val has2fa = u.optInt("has_2fa") == 1
            val c = makePanel()
            addText(c, "${u.optString("role").uppercase()} · ${u.optInt("prop_count")} properti · 2FA: ${if (has2fa) "Aktif" else "Belum"}", 11f, true, if (u.optString("role") == "admin") cAccent else cMuted)
            addText(c, u.optString("name"), 15f, true, cInk)
            addText(c, "${u.optString("email")} · WA ${u.optString("whatsapp")}", 12f, false, cMuted)
            if (has2fa) {
                val row = LinearLayout(this).apply { orientation = LinearLayout.HORIZONTAL; setPadding(0, dp(8), 0, 0) }
                row.addView(actionBtn("Reset 2FA", cWarn) {
                    io.execute {
                        val r = VistApiClient.post("user_reset_2fa", JSONObject().put("id", uid), savedToken())
                        runOnUiThread {
                            Toast.makeText(this, if (r.ok) "2FA pengguna direset." else r.error, Toast.LENGTH_SHORT).show()
                            if (r.ok) loadActiveTab()
                        }
                    }
                })
                c.addView(row)
            }
        }
    }

    private fun renderLaporan(data: JSONObject) {
        toolbar.subtitle = "Laporan & Legal"
        addPageHeader("Laporan Pengguna & Kepatuhan", "Antrean verifikasi properti dan laporan pelanggaran masuk.")

        val verifs = data.optJSONArray("verifications") ?: JSONArray()
        val vPanel = makePanel()
        addPanelTitle(vPanel, "Antrean Verifikasi Properti (${verifs.length()})", "Verifikasi tanpa KTP")
        if (verifs.length() == 0) {
            addText(vPanel, "Tidak ada antrean verifikasi saat ini.", 12.5f, false, cMuted)
        } else {
            for (i in 0 until verifs.length()) {
                val v = verifs.getJSONObject(i)
                addText(vPanel, v.optString("property_title", "Properti #${v.optInt("property_id")}"), 13.5f, true, cInk)
                addText(vPanel, "Status: ${v.optString("status")} · ${v.optString("created_at")}", 11.5f, false, cMuted)
                if (i < verifs.length() - 1) addDivider(vPanel)
            }
        }

        val reps = data.optJSONArray("reports") ?: JSONArray()
        val rPanel = makePanel()
        addPanelTitle(rPanel, "Laporan Masuk Pengguna (${reps.length()})", "Laporan konten & kepatuhan")
        if (reps.length() == 0) {
            addText(rPanel, "Belum ada laporan pelanggaran masuk.", 12.5f, false, cMuted)
        } else {
            for (i in 0 until reps.length()) {
                val r = reps.getJSONObject(i)
                addText(rPanel, "${r.optString("target_type").uppercase()} #${r.optInt("target_id")} · ${r.optString("status")}", 12f, true, cDanger)
                addText(rPanel, r.optString("reason"), 13f, false, cInk)
                addText(rPanel, r.optString("created_at"), 11f, false, cMuted)
                if (i < reps.length() - 1) addDivider(rPanel)
            }
        }
    }

    private fun renderSecurity(data: JSONObject) {
        val blocked = data.optJSONArray("blocked_ips") ?: JSONArray()
        val items = data.optJSONArray("items") ?: JSONArray()
        toolbar.subtitle = "Keamanan & WAF (${blocked.length()} IP)"
        addPageHeader("Keamanan & Perlindungan Situs", "Kelola daftar IP terblokir dan pantau catatan WAF secara langsung.")

        contentList.addView(primaryPillBtn("+ Blokir Alamat IP Manual") { openBlockIpDialog() }.apply {
            layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT).apply { bottomMargin = dp(12) }
        })

        val bPanel = makePanel()
        addPanelTitle(bPanel, "IP Terblokir Aktif (${blocked.length()})", "Ketuk Buka Blokir untuk mencabut")
        if (blocked.length() == 0) {
            addText(bPanel, "Tidak ada IP yang diblokir saat ini.", 12.5f, false, cMuted)
        } else {
            for (i in 0 until blocked.length()) {
                val b = blocked.getJSONObject(i)
                val bid = b.optInt("id")
                addText(bPanel, b.optString("ip_address"), 13.5f, true, cDanger)
                addText(bPanel, "${b.optString("reason")} · ${b.optString("created_at")}", 11.5f, false, cMuted)
                val row = LinearLayout(this).apply { orientation = LinearLayout.HORIZONTAL; setPadding(0, dp(4), 0, dp(4)) }
                row.addView(actionBtn("Buka Blokir", cOk) {
                    io.execute {
                        val r = VistApiClient.post("ip_unblock", JSONObject().put("id", bid), savedToken())
                        runOnUiThread { if (r.ok) loadActiveTab() else Toast.makeText(this, r.error, Toast.LENGTH_SHORT).show() }
                    }
                })
                bPanel.addView(row)
                if (i < blocked.length() - 1) addDivider(bPanel)
            }
        }

        val logPanel = makePanel()
        addPanelTitle(logPanel, "Riwayat Aktivitas Keamanan (${items.length()})", "Catatan WAF, login, dan tindakan owner")
        if (items.length() == 0) {
            addText(logPanel, "Belum ada catatan keamanan.", 12.5f, false, cMuted)
        } else {
            for (i in 0 until items.length()) {
                val s = items.getJSONObject(i)
                val ev = s.optString("event_type")
                val col = if (ev.contains("waf") || ev.contains("ban") || ev.contains("fail")) cDanger else cAccent
                addText(logPanel, "$ev · ${s.optString("ip_address")}", 12.5f, true, col)
                if (s.optString("detail").isNotEmpty()) addText(logPanel, s.optString("detail"), 11.5f, false, cMuted)
                addText(logPanel, s.optString("created_at"), 10.5f, false, cMuted)
                if (i < items.length() - 1) addDivider(logPanel)
            }
        }
    }

    private fun openBlockIpDialog() {
        val box = LinearLayout(this).apply { orientation = LinearLayout.VERTICAL; setPadding(dp(18), dp(12), dp(18), dp(8)) }
        val etIp = EditText(this).apply { hint = "Alamat IP (mis. 185.220.101.1)" }
        val etReason = EditText(this).apply { hint = "Alasan pemblokiran" }
        box.addView(etIp); box.addView(etReason)
        AlertDialog.Builder(this)
            .setTitle("Blokir Alamat IP")
            .setView(box)
            .setPositiveButton("Blokir") { _, _ ->
                io.execute {
                    val r = VistApiClient.post("ip_block", JSONObject().put("ip_address", etIp.text.toString().trim()).put("reason", etReason.text.toString().trim()), savedToken())
                    runOnUiThread {
                        Toast.makeText(this, if (r.ok) "IP berhasil diblokir." else r.error, Toast.LENGTH_SHORT).show()
                        if (r.ok) loadActiveTab()
                    }
                }
            }
            .setNegativeButton("Batal", null)
            .show()
    }

    private fun renderSistem(sys: JSONObject) {
        toolbar.subtitle = "Info Situs & Server"
        addPageHeader("Status Kesehatan Sistem & Server", "Ringkasan layanan aktif pada vist.my.id dan aplikasi VIST Owner.")

        val p = makePanel()
        addPanelTitle(p, "Informasi Layanan Aktif", sys.optString("domain", "vist.my.id"))
        addKeyValueRow(p, "Akun Owner", sys.optString("admin_email"))
        addKeyValueRow(p, "Versi Aplikasi", "VIST Owner Native v2.1.1")
        addKeyValueRow(p, "Versi PHP", sys.optString("php_version"))
        addKeyValueRow(p, "Database", sys.optString("mysql_version"))
        addKeyValueRow(p, "Autentikasi 2FA", if (sys.optBoolean("twofa_enabled")) "Aktif ✓" else "Belum Aktif")
        addKeyValueRow(p, "Login Sidik Jari", if (isBiometricAvailable()) "Aktif ✓" else "Tidak didukung perangkat")
        addKeyValueRow(p, "Perlindungan WAF", if (sys.optBoolean("waf_active")) "Aktif ✓" else "Nonaktif")
        addKeyValueRow(p, "Widget Layar Utama", if (sys.optBoolean("widget_ready")) "Tersinkron ✓" else "Belum tersinkron")
        addKeyValueRow(p, "Waktu Server", sys.optString("server_time"))

        p.addView(primaryPillBtn("Segarkan Widget Layar Utama Sekarang") {
            VistOwnerWidgetProvider.requestRefresh(applicationContext)
            Toast.makeText(this, "Widget layar utama sedang diperbarui...", Toast.LENGTH_SHORT).show()
        }.apply {
            layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT).apply { topMargin = dp(12) }
        })
    }

    private fun captureShareIntent(intent: Intent?): Boolean {
        if (intent == null || intent.action != Intent.ACTION_SEND) return false
        val txt = intent.getStringExtra(Intent.EXTRA_TEXT).orEmpty().trim()
        val subj = intent.getStringExtra(Intent.EXTRA_SUBJECT).orEmpty().trim()
        var found = false
        if (txt.isNotEmpty()) {
            val urlMatch = Regex("https?://\\S+").find(txt)?.value
            pendingShareUrl = urlMatch ?: ""
            pendingShareTitle = subj.ifEmpty { txt.replace(urlMatch.orEmpty(), "").trim().take(120) }
            found = true
        }
        val uri: Uri? = if (Build.VERSION.SDK_INT >= 33) {
            intent.getParcelableExtra(Intent.EXTRA_STREAM, Uri::class.java)
        } else {
            @Suppress("DEPRECATION") intent.getParcelableExtra(Intent.EXTRA_STREAM)
        }
        if (uri != null) {
            try {
                contentResolver.openInputStream(uri)?.use { ins ->
                    val bytes = ins.readBytes()
                    if (bytes.size <= 2 * 1024 * 1024) {
                        pendingShareImageB64 = Base64.encodeToString(bytes, Base64.NO_WRAP)
                        found = true
                    }
                }
            } catch (_: Exception) {}
        }
        return found
    }

    private fun clearPendingShare() {
        pendingShareUrl = null
        pendingShareTitle = null
        pendingShareImageB64 = null
    }

    private fun detectPartnerName(url: String): String {
        val u = url.lowercase(Locale.ROOT)
        return when {
            u.contains("blibli") -> "Blibli"
            u.contains("tiket.com") -> "tiket.com"
            u.contains("shopee") -> "Shopee"
            u.contains("tokopedia") -> "Tokopedia"
            u.contains("traveloka") -> "Traveloka"
            else -> "Partner Resmi"
        }
    }

    private fun addPageHeader(title: String, sub: String) {
        contentList.addView(TextView(this).apply {
            text = title
            textSize = 20f
            setTypeface(null, Typeface.BOLD)
            letterSpacing = -0.03f
            setTextColor(cInk)
        })
        contentList.addView(TextView(this).apply {
            text = sub
            textSize = 12.5f
            letterSpacing = -0.01f
            setTextColor(cMuted)
            setPadding(0, dp(3), 0, dp(14))
        })
    }

    private fun makePanel(): LinearLayout {
        val card = MaterialCardView(this).apply {
            radius = dp(18).toFloat()
            cardElevation = dp(1).toFloat()
            setCardBackgroundColor(cBg)
            strokeWidth = dp(1)
            strokeColor = cLine
        }
        val inner = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(dp(16), dp(14), dp(16), dp(14))
        }
        card.addView(inner)
        contentList.addView(card, LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT).apply {
            bottomMargin = dp(12)
        })
        return inner
    }

    private fun addPanelTitle(parent: LinearLayout, title: String, sub: String) {
        parent.addView(TextView(this).apply {
            text = title
            textSize = 15f
            setTypeface(null, Typeface.BOLD)
            letterSpacing = -0.02f
            setTextColor(cInk)
        })
        if (sub.isNotEmpty()) {
            parent.addView(TextView(this).apply {
                text = sub
                textSize = 11.5f
                setTextColor(cMuted)
                setPadding(0, dp(2), 0, dp(10))
            })
        }
    }

    private fun kpiTile(label: String, value: String, sub: String, colorInt: Int): MaterialCardView {
        val card = MaterialCardView(this).apply {
            radius = dp(16).toFloat()
            cardElevation = dp(1).toFloat()
            setCardBackgroundColor(cBg)
            strokeWidth = dp(1)
            strokeColor = cLine
        }
        val box = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(dp(14), dp(12), dp(14), dp(12))
        }
        box.addView(TextView(this).apply {
            text = label
            textSize = 11.5f
            setTypeface(null, Typeface.BOLD)
            setTextColor(cMuted)
        })
        box.addView(TextView(this).apply {
            text = value
            textSize = 22f
            setTypeface(null, Typeface.BOLD)
            letterSpacing = -0.03f
            fontFeatureSettings = "tnum"
            setTextColor(colorInt)
            setPadding(0, dp(2), 0, dp(2))
        })
        box.addView(TextView(this).apply {
            text = sub
            textSize = 11f
            setTextColor(cMuted)
        })
        card.addView(box)
        return card
    }

    private fun addProgressBarRow(parent: LinearLayout, left: String, right: String, ratio: Float, fillColor: Int) {
        val meta = LinearLayout(this).apply {
            orientation = LinearLayout.HORIZONTAL
            layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT).apply { topMargin = dp(6) }
        }
        meta.addView(TextView(this).apply {
            text = left
            textSize = 12.5f
            setTypeface(null, Typeface.BOLD)
            setTextColor(cInk)
            layoutParams = LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f)
        })
        meta.addView(TextView(this).apply {
            text = right
            textSize = 11.5f
            fontFeatureSettings = "tnum"
            setTextColor(cMuted)
        })
        parent.addView(meta)

        val track = LinearLayout(this).apply {
            orientation = LinearLayout.HORIZONTAL
            background = GradientDrawable().apply { cornerRadius = dp(99).toFloat(); setColor(cSurfaceAlt) }
            layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, dp(8)).apply {
                topMargin = dp(4)
                bottomMargin = dp(6)
            }
        }
        val pct = ratio.coerceIn(0.05f, 1f)
        track.addView(View(this).apply {
            background = GradientDrawable().apply { cornerRadius = dp(99).toFloat(); setColor(fillColor) }
            layoutParams = LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.MATCH_PARENT, pct)
        })
        if (pct < 1f) {
            track.addView(View(this).apply {
                layoutParams = LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.MATCH_PARENT, 1f - pct)
            })
        }
        parent.addView(track)
    }

    private fun addKeyValueRow(parent: LinearLayout, k: String, v: String) {
        val row = LinearLayout(this).apply {
            orientation = LinearLayout.HORIZONTAL
            setPadding(0, dp(6), 0, dp(6))
        }
        row.addView(TextView(this).apply {
            text = k
            textSize = 12.5f
            setTextColor(cMuted)
            layoutParams = LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f)
        })
        row.addView(TextView(this).apply {
            text = v
            textSize = 12.5f
            setTypeface(null, Typeface.BOLD)
            setTextColor(cInk)
        })
        parent.addView(row)
        addDivider(parent)
    }

    private fun addDivider(parent: LinearLayout) {
        parent.addView(View(this).apply {
            setBackgroundColor(cLine)
            layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, dp(1)).apply {
                topMargin = dp(6)
                bottomMargin = dp(6)
            }
        })
    }

    private fun addEmptyNote(msg: String) {
        val card = makePanel()
        card.addView(TextView(this).apply {
            text = msg
            textSize = 13f
            gravity = Gravity.CENTER
            setTextColor(cMuted)
            setPadding(dp(8), dp(14), dp(8), dp(14))
        })
    }

    private fun addText(parent: LinearLayout, text: String, sp: Float, bold: Boolean, colorInt: Int) {
        parent.addView(TextView(this).apply {
            this.text = text
            textSize = sp
            letterSpacing = if (bold) -0.015f else -0.01f
            setTextColor(colorInt)
            if (bold) setTypeface(null, Typeface.BOLD)
        })
    }

    private fun primaryPillBtn(label: String, onClick: () -> Unit): MaterialButton {
        return MaterialButton(this).apply {
            text = label
            isAllCaps = false
            textSize = 13f
            setTypeface(null, Typeface.BOLD)
            setBackgroundColor(cAccent)
            setTextColor(Color.WHITE)
            cornerRadius = dp(99)
            setOnClickListener { onClick() }
        }
    }

    private fun actionBtn(label: String, colorInt: Int, onClick: () -> Unit): MaterialButton {
        return MaterialButton(this).apply {
            text = label
            isAllCaps = false
            textSize = 11.5f
            setBackgroundColor(colorInt)
            setTextColor(Color.WHITE)
            cornerRadius = dp(99)
            minHeight = 0
            minimumHeight = dp(34)
            setPadding(dp(12), dp(4), dp(12), dp(4))
            layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.WRAP_CONTENT, LinearLayout.LayoutParams.WRAP_CONTENT).apply {
                marginEnd = dp(6)
            }
            setOnClickListener { onClick() }
        }
    }

    private fun weightParams(w: Float, endMarginDp: Int): LinearLayout.LayoutParams {
        return LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, w).apply {
            marginEnd = dp(endMarginDp)
            bottomMargin = dp(10)
        }
    }

    private fun dp(v: Int): Int = (v * resources.displayMetrics.density).toInt()
}
