package id.my.vist.owner

import android.content.Context
import android.content.Intent
import android.graphics.Color
import android.graphics.Typeface
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.util.Base64
import android.view.Gravity
import android.view.View
import android.widget.EditText
import android.widget.LinearLayout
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

    private lateinit var mainContainer: View
    private lateinit var loginContainer: View
    private lateinit var toolbar: MaterialToolbar
    private lateinit var swipeRefresh: SwipeRefreshLayout
    private lateinit var contentList: LinearLayout
    private lateinit var bottomNav: BottomNavigationView

    private lateinit var etEmail: TextInputEditText
    private lateinit var etPassword: TextInputEditText
    private lateinit var etTotp: TextInputEditText
    private lateinit var tvLoginError: TextView
    private lateinit var btnLogin: MaterialButton

    private var activeTab = "overview"
    private var unlocked = false
    private var pendingShareUrl: String? = null
    private var pendingShareTitle: String? = null
    private var pendingShareImageB64: String? = null

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        setContentView(R.layout.activity_main)

        mainContainer = findViewById(R.id.mainAppContainer)
        loginContainer = findViewById(R.id.loginContainer)
        toolbar = findViewById(R.id.topAppBar)
        swipeRefresh = findViewById(R.id.swipeRefresh)
        contentList = findViewById(R.id.contentList)
        bottomNav = findViewById(R.id.bottomNav)

        etEmail = findViewById(R.id.etEmail)
        etPassword = findViewById(R.id.etPassword)
        etTotp = findViewById(R.id.etTotp)
        tvLoginError = findViewById(R.id.tvLoginError)
        btnLogin = findViewById(R.id.btnLogin)

        toolbar.inflateMenu(R.menu.top_menu)
        toolbar.setOnMenuItemClickListener { item ->
            when (item.itemId) {
                R.id.action_refresh -> { loadActiveTab(); true }
                R.id.action_lock -> { confirmLogout(); true }
                else -> false
            }
        }

        swipeRefresh.setColorSchemeColors(Color.parseColor("#0F766E"))
        swipeRefresh.setOnRefreshListener { loadActiveTab() }

        bottomNav.setOnItemSelectedListener { item ->
            activeTab = when (item.itemId) {
                R.id.nav_overview -> "overview"
                R.id.nav_properties -> "properties"
                R.id.nav_partner -> "partners"
                R.id.nav_users -> "interactions"
                R.id.nav_security -> "security"
                else -> "overview"
            }
            loadActiveTab()
            true
        }

        btnLogin.setOnClickListener { performLogin() }
        captureShareIntent(intent)

        if (savedToken().isNotEmpty()) {
            showAppAndUnlock()
        } else {
            showLogin()
        }
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        setIntent(intent)
        if (captureShareIntent(intent) && savedToken().isNotEmpty()) {
            activeTab = "partners"
            bottomNav.selectedItemId = R.id.nav_partner
            openPartnerAddDialog(pendingShareUrl.orEmpty(), pendingShareTitle.orEmpty(), pendingShareImageB64)
            clearPendingShare()
        }
    }

    private fun prefs() = getSharedPreferences("vist_owner_prefs", Context.MODE_PRIVATE)
    private fun savedToken(): String = prefs().getString("native_token", "").orEmpty().trim()

    private fun showLogin() {
        mainContainer.visibility = View.GONE
        loginContainer.visibility = View.VISIBLE
    }

    private fun showAppAndUnlock() {
        loginContainer.visibility = View.GONE
        mainContainer.visibility = View.VISIBLE
        if (!unlocked) {
            val bm = BiometricManager.from(this)
            val canBio = bm.canAuthenticate(BiometricManager.Authenticators.BIOMETRIC_WEAK or BiometricManager.Authenticators.DEVICE_CREDENTIAL)
            if (canBio == BiometricManager.BIOMETRIC_SUCCESS) {
                val prompt = BiometricPrompt(this, ContextCompat.getMainExecutor(this), object : BiometricPrompt.AuthenticationCallback() {
                    override fun onAuthenticationSucceeded(result: BiometricPrompt.AuthenticationResult) {
                        unlocked = true
                        onReadyAfterAuth()
                    }
                    override fun onAuthenticationError(errorCode: Int, errString: CharSequence) {
                        unlocked = true
                        onReadyAfterAuth()
                    }
                })
                val info = BiometricPrompt.PromptInfo.Builder()
                    .setTitle("Buka VIST Owner")
                    .setSubtitle("Verifikasi biometrik atau kunci layar")
                    .setAllowedAuthenticators(BiometricManager.Authenticators.BIOMETRIC_WEAK or BiometricManager.Authenticators.DEVICE_CREDENTIAL)
                    .build()
                prompt.authenticate(info)
                return
            }
            unlocked = true
        }
        onReadyAfterAuth()
    }

    private fun onReadyAfterAuth() {
        VistOwnerWidgetProvider.requestRefresh(applicationContext)
        if (pendingShareUrl != null || pendingShareImageB64 != null) {
            activeTab = "partners"
            bottomNav.selectedItemId = R.id.nav_partner
            openPartnerAddDialog(pendingShareUrl.orEmpty(), pendingShareTitle.orEmpty(), pendingShareImageB64)
            clearPendingShare()
        } else {
            loadActiveTab()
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
                        .apply()
                    unlocked = true
                    etPassword.setText("")
                    etTotp.setText("")
                    showAppAndUnlock()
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
            .setMessage("Sesi native dan sinkronisasi widget akan dihentikan.")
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
            "properties" -> "properties"
            "partners" -> "partners"
            "interactions" -> "interactions"
            "security" -> "security"
            else -> "dashboard"
        }
        io.execute {
            val res = VistApiClient.get(apiAction, tok)
            runOnUiThread {
                swipeRefresh.isRefreshing = false
                if (res.code == 401) {
                    prefs().edit().remove("native_token").apply()
                    Toast.makeText(this, "Sesi berakhir, silakan login ulang.", Toast.LENGTH_LONG).show()
                    showLogin()
                    return@runOnUiThread
                }
                if (!res.ok) {
                    Toast.makeText(this, res.error, Toast.LENGTH_SHORT).show()
                    return@runOnUiThread
                }
                contentList.removeAllViews()
                when (activeTab) {
                    "overview" -> renderDashboard(res.json)
                    "properties" -> renderProperties(res.json.optJSONArray("items") ?: JSONArray())
                    "partners" -> renderPartners(res.json.optJSONArray("items") ?: JSONArray())
                    "interactions" -> renderInteractions(res.json.optJSONArray("items") ?: JSONArray())
                    "security" -> renderSecurity(res.json.optJSONArray("items") ?: JSONArray())
                }
            }
        }
    }

    private fun renderDashboard(data: JSONObject) {
        val stats = data.optJSONObject("stats") ?: JSONObject()
        val upd = data.optString("updated_at", "")
        toolbar.subtitle = "Live · $upd"

        val hero = makeCard("#0B1F24")
        addText(hero, "Halo, ${data.optString("admin_name", "Owner")}", 18f, true, "#FFFFFF")
        addText(hero, "Pantauan Realtime vist.my.id · $upd", 12f, false, "#94A3B8")
        contentList.addView(hero)

        val row1 = LinearLayout(this).apply { orientation = LinearLayout.HORIZONTAL }
        row1.addView(kpiTile("Kunjungan 24j", stats.optInt("views_24h").toString(), "#0F766E"), weightParams(1f, 6))
        row1.addView(kpiTile("Interaksi 24j", stats.optInt("interactions_24h").toString(), "#0369A1"), weightParams(1f, 0))
        contentList.addView(row1)

        val row2 = LinearLayout(this).apply { orientation = LinearLayout.HORIZONTAL }
        row2.addView(kpiTile("Moderasi", stats.optInt("pending_props").toString(), "#D97706"), weightParams(1f, 6))
        row2.addView(kpiTile("Blokir WAF 24j", stats.optInt("waf_blocks_24h").toString(), "#DC2626"), weightParams(1f, 0))
        contentList.addView(row2)

        val row3 = LinearLayout(this).apply { orientation = LinearLayout.HORIZONTAL }
        row3.addView(kpiTile("Hunian Tayang", stats.optInt("published_props").toString(), "#047857"), weightParams(1f, 6))
        row3.addView(kpiTile("Klik Partner", stats.optInt("partner_clicks").toString(), "#0F172A"), weightParams(1f, 0))
        contentList.addView(row3)

        addSectionHeader("Aktivitas Pengunjung Terbaru")
        val recent = data.optJSONArray("recent") ?: JSONArray()
        if (recent.length() == 0) {
            addEmptyNote("Belum ada aktivitas baru.")
        } else {
            for (i in 0 until recent.length()) {
                val r = recent.getJSONObject(i)
                val c = makeCard("#FFFFFF")
                addText(c, "${r.optString("event_type").uppercase()} · ${r.optString("actor_name")}", 13f, true, "#0F172A")
                addText(c, "${r.optString("card_key")} — ${r.optString("note")}", 12f, false, "#52676D")
                addText(c, r.optString("created_at"), 11f, false, "#94A3B8")
                contentList.addView(c)
            }
        }
    }

    private fun renderProperties(items: JSONArray) {
        toolbar.subtitle = "Moderasi Hunian (${items.length()})"
        if (items.length() == 0) {
            addEmptyNote("Belum ada iklan properti.")
            return
        }
        for (i in 0 until items.length()) {
            val p = items.getJSONObject(i)
            val pid = p.optInt("id")
            val st = p.optString("status")
            val c = makeCard("#FFFFFF")
            val stColor = when (st) {
                "published" -> "#047857"
                "pending" -> "#D97706"
                else -> "#DC2626"
            }
            addText(c, "${st.uppercase()} · ${p.optString("category").uppercase()} · ${p.optString("city")}", 11f, true, stColor)
            addText(c, p.optString("title"), 15f, true, "#0F172A")
            addText(c, "Rp ${rupiahFmt.format(p.optLong("price_amount"))} / ${p.optString("price_unit")} · ${p.optInt("views_count")} views · ${p.optInt("wa_clicks")} WA", 12f, false, "#52676D")

            val btnRow = LinearLayout(this).apply {
                orientation = LinearLayout.HORIZONTAL
                setPadding(0, dp(8), 0, 0)
            }
            if (st != "published") {
                btnRow.addView(actionBtn("Tayangkan", "#0F766E") { mutateProp(pid, "published") })
            }
            if (st != "rejected") {
                btnRow.addView(actionBtn("Tolak", "#D97706") { mutateProp(pid, "rejected") })
            }
            btnRow.addView(actionBtn("Hapus", "#DC2626") { mutateProp(pid, "delete") })
            c.addView(btnRow)
            contentList.addView(c)
        }
    }

    private fun mutateProp(id: Int, mode: String) {
        io.execute {
            val res = VistApiClient.post("property_status", JSONObject().apply {
                put("id", id); put("mode", mode)
            }, savedToken())
            runOnUiThread {
                Toast.makeText(this, if (res.ok) "Status diperbarui." else res.error, Toast.LENGTH_SHORT).show()
                if (res.ok) loadActiveTab()
            }
        }
    }

    private fun renderPartners(items: JSONArray) {
        toolbar.subtitle = "Partner & Affiliate (${items.length()})"
        val addBtn = MaterialButton(this).apply {
            text = "+ Tambah Partner Baru"
            isAllCaps = false
            setBackgroundColor(Color.parseColor("#0F766E"))
            setTextColor(Color.WHITE)
            cornerRadius = dp(12)
            setOnClickListener { openPartnerAddDialog("", "", null) }
        }
        contentList.addView(addBtn, LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT).apply {
            bottomMargin = dp(12)
        })

        if (items.length() == 0) {
            addEmptyNote("Belum ada penawaran partner.")
            return
        }
        for (i in 0 until items.length()) {
            val a = items.getJSONObject(i)
            val id = a.optInt("id")
            val active = a.optInt("is_active") == 1
            val c = makeCard("#FFFFFF")
            addText(c, "${if (active) "AKTIF" else "NONAKTIF"} · ${a.optString("partner_name")} · ${a.optString("category")}", 11f, true, if (active) "#0F766E" else "#94A3B8")
            addText(c, a.optString("title"), 15f, true, "#0F172A")
            addText(c, "${a.optInt("clicks_count")} klik · ${a.optString("affiliate_url").take(55)}", 12f, false, "#52676D")
            val row = LinearLayout(this).apply {
                orientation = LinearLayout.HORIZONTAL
                setPadding(0, dp(8), 0, 0)
            }
            row.addView(actionBtn(if (active) "Nonaktifkan" else "Aktifkan", "#0369A1") {
                io.execute {
                    val r = VistApiClient.post("partner_toggle", JSONObject().put("id", id), savedToken())
                    runOnUiThread { if (r.ok) loadActiveTab() else Toast.makeText(this, r.error, Toast.LENGTH_SHORT).show() }
                }
            })
            row.addView(actionBtn("Hapus", "#DC2626") {
                io.execute {
                    val r = VistApiClient.post("partner_delete", JSONObject().put("id", id), savedToken())
                    runOnUiThread { if (r.ok) loadActiveTab() else Toast.makeText(this, r.error, Toast.LENGTH_SHORT).show() }
                }
            })
            c.addView(row)
            contentList.addView(c)
        }
    }

    private fun openPartnerAddDialog(prefillUrl: String, prefillTitle: String, photoB64: String?) {
        val box = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(dp(18), dp(12), dp(18), dp(8))
        }
        val etName = EditText(this).apply { hint = "Nama Partner (mis. Blibli Tiket)"; setText(detectPartnerName(prefillUrl)) }
        val etCat = EditText(this).apply { hint = "Kategori (pesawat/hotel/bus/keperluan-hunian/oleh-oleh)"; setText("pesawat") }
        val etTitle = EditText(this).apply { hint = "Judul Penawaran"; setText(prefillTitle) }
        val etUrl = EditText(this).apply { hint = "Tautan HTTPS Partner"; setText(prefillUrl) }
        box.addView(etName); box.addView(etCat); box.addView(etTitle); box.addView(etUrl)
        if (!photoB64.isNullOrEmpty()) {
            box.addView(TextView(this).apply {
                text = "✓ Foto dari share marketplace siap diunggah"
                setTextColor(Color.parseColor("#0F766E"))
                textSize = 12f
                setPadding(0, dp(6), 0, 0)
            })
        }

        AlertDialog.Builder(this)
            .setTitle("Simpan Partner ke VIST")
            .setView(box)
            .setPositiveButton("Simpan") { _, _ ->
                val payload = JSONObject().apply {
                    put("partner_name", etName.text.toString().trim())
                    put("category", etCat.text.toString().trim())
                    put("title", etTitle.text.toString().trim())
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

    private fun renderInteractions(items: JSONArray) {
        toolbar.subtitle = "Komentar & Interaksi (${items.length()})"
        if (items.length() == 0) {
            addEmptyNote("Belum ada komentar pengunjung.")
            return
        }
        for (i in 0 until items.length()) {
            val cm = items.getJSONObject(i)
            val cid = cm.optInt("id")
            val c = makeCard("#FFFFFF")
            addText(c, "${cm.optString("author_name")} · ${cm.optString("card_key")}", 12f, true, "#0F766E")
            addText(c, cm.optString("body"), 14f, false, "#0F172A")
            addText(c, "${cm.optString("ip_address")} · ${cm.optString("created_at")}", 11f, false, "#94A3B8")
            val row = LinearLayout(this).apply { orientation = LinearLayout.HORIZONTAL; setPadding(0, dp(8), 0, 0) }
            row.addView(actionBtn("Hapus", "#D97706") { mutateComment(cid, "comment_delete") })
            row.addView(actionBtn("Hapus + Ban IP", "#DC2626") { mutateComment(cid, "comment_delete_ban") })
            c.addView(row)
            contentList.addView(c)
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

    private fun renderSecurity(items: JSONArray) {
        toolbar.subtitle = "Log Keamanan & WAF (${items.length()})"
        if (items.length() == 0) {
            addEmptyNote("Tidak ada catatan keamanan terbaru.")
            return
        }
        for (i in 0 until items.length()) {
            val s = items.getJSONObject(i)
            val ev = s.optString("event_type")
            val c = makeCard("#FFFFFF")
            val col = if (ev.contains("waf") || ev.contains("ban") || ev.contains("fail")) "#DC2626" else "#0F766E"
            addText(c, "$ev · ${s.optString("ip_address")}", 13f, true, col)
            if (s.optString("detail").isNotEmpty()) addText(c, s.optString("detail"), 12f, false, "#52676D")
            addText(c, s.optString("created_at"), 11f, false, "#94A3B8")
            contentList.addView(c)
        }
    }

    private fun captureShareIntent(intent: Intent?): Boolean {
        if (intent == null || intent.action != Intent.ACTION_SEND) return false
        val txt = intent.getStringExtra(Intent.EXTRA_TEXT).orEmpty().trim()
        val subj = intent.getStringExtra(Intent.EXTRA_SUBJECT).orEmpty().trim()
        var found = false
        if (txt.isNotEmpty()) {
            val urlMatch = Regex("https?://\S+").find(txt)?.value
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

    private fun makeCard(bgHex: String): LinearLayout {
        val card = MaterialCardView(this).apply {
            radius = dp(16).toFloat()
            cardElevation = dp(1).toFloat()
            setCardBackgroundColor(Color.parseColor(bgHex))
            strokeWidth = dp(1)
            strokeColor = Color.parseColor("#E3EEEE")
        }
        val inner = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(dp(14), dp(12), dp(14), dp(12))
        }
        card.addView(inner)
        contentList.addView(card, LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT).apply {
            bottomMargin = dp(10)
        })
        return inner
    }

    private fun kpiTile(label: String, value: String, colorHex: String): MaterialCardView {
        val card = MaterialCardView(this).apply {
            radius = dp(16).toFloat()
            cardElevation = dp(1).toFloat()
            setCardBackgroundColor(Color.WHITE)
            strokeWidth = dp(1)
            strokeColor = Color.parseColor("#E3EEEE")
        }
        val box = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(dp(14), dp(12), dp(14), dp(12))
        }
        addText(box, label, 11f, true, "#52676D")
        addText(box, value, 22f, true, colorHex)
        card.addView(box)
        return card
    }

    private fun addSectionHeader(title: String) {
        val tv = TextView(this).apply {
            text = title
            textSize = 14f
            setTypeface(null, Typeface.BOLD)
            setTextColor(Color.parseColor("#0F172A"))
            setPadding(dp(2), dp(10), 0, dp(8))
        }
        contentList.addView(tv)
    }

    private fun addEmptyNote(msg: String) {
        val tv = TextView(this).apply {
            text = msg
            textSize = 13f
            gravity = Gravity.CENTER
            setTextColor(Color.parseColor("#52676D"))
            setPadding(dp(16), dp(32), dp(16), dp(32))
        }
        contentList.addView(tv)
    }

    private fun addText(parent: LinearLayout, text: String, sp: Float, bold: Boolean, hex: String) {
        parent.addView(TextView(this).apply {
            this.text = text
            textSize = sp
            setTextColor(Color.parseColor(hex))
            if (bold) setTypeface(null, Typeface.BOLD)
        })
    }

    private fun actionBtn(label: String, hex: String, onClick: () -> Unit): MaterialButton {
        return MaterialButton(this).apply {
            text = label
            isAllCaps = false
            textSize = 12f
            setBackgroundColor(Color.parseColor(hex))
            setTextColor(Color.WHITE)
            cornerRadius = dp(10)
            minHeight = 0
            minimumHeight = dp(34)
            setPadding(dp(12), dp(4), dp(12), dp(4))
            layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.WRAP_CONTENT, LinearLayout.LayoutParams.WRAP_CONTENT).apply {
                marginEnd = dp(8)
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
