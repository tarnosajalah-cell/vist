package id.my.vist.owner

import android.app.PendingIntent
import android.appwidget.AppWidgetManager
import android.appwidget.AppWidgetProvider
import android.content.ComponentName
import android.content.Context
import android.content.Intent
import android.widget.RemoteViews
import org.json.JSONObject
import java.net.HttpURLConnection
import java.net.URL
import java.util.concurrent.Executors

class VistOwnerWidgetProvider : AppWidgetProvider() {

    override fun onUpdate(context: Context, appWidgetManager: AppWidgetManager, appWidgetIds: IntArray) {
        val pendingResult = goAsync()
        executor.execute {
            try {
                fetchAndRender(context, appWidgetManager, appWidgetIds)
            } finally {
                pendingResult.finish()
            }
        }
    }

    override fun onReceive(context: Context, intent: Intent) {
        super.onReceive(context, intent)
        if (intent.action == ACTION_REFRESH) {
            val mgr = AppWidgetManager.getInstance(context)
            val ids = mgr.getAppWidgetIds(ComponentName(context, VistOwnerWidgetProvider::class.java))
            if (ids.isNotEmpty()) {
                val pendingResult = goAsync()
                executor.execute {
                    try {
                        fetchAndRender(context, mgr, ids)
                    } finally {
                        pendingResult.finish()
                    }
                }
            }
        }
    }

    companion object {
        const val ACTION_REFRESH = "id.my.vist.owner.ACTION_WIDGET_REFRESH"
        private const val ENDPOINT = "https://vist.my.id/api_owner_widget.php"
        private val executor = Executors.newSingleThreadExecutor()

        fun requestRefresh(context: Context) {
            val intent = Intent(context, VistOwnerWidgetProvider::class.java).apply {
                action = ACTION_REFRESH
            }
            context.sendBroadcast(intent)
        }

        private fun fetchAndRender(context: Context, manager: AppWidgetManager, ids: IntArray) {
            val prefs = context.getSharedPreferences("vist_owner_prefs", Context.MODE_PRIVATE)
            val token = prefs.getString("widget_token", "").orEmpty().trim()

            var viewsText = "-"
            var interactText = "-"
            var pendingText = "-"
            var wafText = "-"
            var statusText = if (token.isEmpty()) "Buka VIST Owner dulu" else "Memuat..."

            if (token.isNotEmpty()) {
                try {
                    val conn = (URL(ENDPOINT).openConnection() as HttpURLConnection).apply {
                        requestMethod = "GET"
                        connectTimeout = 8000
                        readTimeout = 8000
                        setRequestProperty("X-Vist-Widget-Token", token)
                        setRequestProperty("Accept", "application/json")
                        setRequestProperty("User-Agent", "VistOwnerNative/2.0.1")
                    }
                    val code = conn.responseCode
                    if (code == 200) {
                        val body = conn.inputStream.bufferedReader().use { it.readText() }
                        val json = JSONObject(body)
                        if (json.optBoolean("ok", false)) {
                            viewsText = json.optInt("views_24h", 0).toString()
                            interactText = json.optInt("interactions_24h", 0).toString()
                            pendingText = json.optInt("pending_props", 0).toString()
                            wafText = json.optInt("waf_blocks_24h", 0).toString()
                            val upd = json.optString("updated_at", "")
                            statusText = if (upd.isNotEmpty()) "Live · $upd" else "Live"
                            prefs.edit()
                                .putString("w_views", viewsText)
                                .putString("w_interact", interactText)
                                .putString("w_pending", pendingText)
                                .putString("w_waf", wafText)
                                .putString("w_status", statusText)
                                .apply()
                        } else {
                            statusText = "Sinkron ulang di app"
                        }
                    } else if (code == 401) {
                        statusText = "Buka VIST Owner dulu"
                    } else {
                        viewsText = prefs.getString("w_views", "-") ?: "-"
                        interactText = prefs.getString("w_interact", "-") ?: "-"
                        pendingText = prefs.getString("w_pending", "-") ?: "-"
                        wafText = prefs.getString("w_waf", "-") ?: "-"
                        statusText = "Offline · " + (prefs.getString("w_status", "Tunggu") ?: "Tunggu")
                    }
                    conn.disconnect()
                } catch (_: Exception) {
                    viewsText = prefs.getString("w_views", "-") ?: "-"
                    interactText = prefs.getString("w_interact", "-") ?: "-"
                    pendingText = prefs.getString("w_pending", "-") ?: "-"
                    wafText = prefs.getString("w_waf", "-") ?: "-"
                    statusText = "Offline · Ketuk ↻"
                }
            }

            val openIntent = Intent(context, MainActivity::class.java).apply {
                flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_SINGLE_TOP or Intent.FLAG_ACTIVITY_CLEAR_TOP
            }
            val openPi = PendingIntent.getActivity(
                context, 1001, openIntent,
                PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
            )

            val refreshIntent = Intent(context, VistOwnerWidgetProvider::class.java).apply {
                action = ACTION_REFRESH
            }
            val refreshPi = PendingIntent.getBroadcast(
                context, 1002, refreshIntent,
                PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
            )

            for (appWidgetId in ids) {
                val rv = RemoteViews(context.packageName, R.layout.widget_vist_owner)
                rv.setTextViewText(R.id.wValViews, viewsText)
                rv.setTextViewText(R.id.wValInteract, interactText)
                rv.setTextViewText(R.id.wValPending, pendingText)
                rv.setTextViewText(R.id.wValWaf, wafText)
                rv.setTextViewText(R.id.wStatusText, statusText)
                rv.setOnClickPendingIntent(R.id.widgetRoot, openPi)
                rv.setOnClickPendingIntent(R.id.wRefreshBtn, refreshPi)
                manager.updateAppWidget(appWidgetId, rv)
            }
        }
    }
}
