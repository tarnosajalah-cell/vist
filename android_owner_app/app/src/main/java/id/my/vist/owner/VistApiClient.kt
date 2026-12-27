package id.my.vist.owner

import org.json.JSONObject
import java.io.OutputStreamWriter
import java.net.HttpURLConnection
import java.net.URL

object VistApiClient {
    private const val BASE = "https://vist.my.id/api_owner_native.php"

    data class ApiResult(val ok: Boolean, val code: Int, val json: JSONObject, val error: String)

    fun get(action: String, token: String): ApiResult {
        return try {
            val conn = (URL("$BASE?action=$action").openConnection() as HttpURLConnection).apply {
                requestMethod = "GET"
                connectTimeout = 10000
                readTimeout = 12000
                setRequestProperty("Accept", "application/json")
                setRequestProperty("User-Agent", "VistOwnerNative/2.0.0")
                if (token.isNotEmpty()) {
                    setRequestProperty("Authorization", "Bearer $token")
                    setRequestProperty("X-Vist-Owner-Token", token)
                }
            }
            readResponse(conn)
        } catch (e: Exception) {
            ApiResult(false, 0, JSONObject(), "Koneksi terganggu. Coba lagi.")
        }
    }

    fun post(action: String, body: JSONObject, token: String = ""): ApiResult {
        return try {
            body.put("action", action)
            val conn = (URL(BASE).openConnection() as HttpURLConnection).apply {
                requestMethod = "POST"
                doOutput = true
                connectTimeout = 12000
                readTimeout = 15000
                setRequestProperty("Content-Type", "application/json; charset=UTF-8")
                setRequestProperty("Accept", "application/json")
                setRequestProperty("User-Agent", "VistOwnerNative/2.0.0")
                if (token.isNotEmpty()) {
                    setRequestProperty("Authorization", "Bearer $token")
                    setRequestProperty("X-Vist-Owner-Token", token)
                }
            }
            OutputStreamWriter(conn.outputStream, Charsets.UTF_8).use { it.write(body.toString()) }
            readResponse(conn)
        } catch (e: Exception) {
            ApiResult(false, 0, JSONObject(), "Gagal terhubung ke server VIST.")
        }
    }

    private fun readResponse(conn: HttpURLConnection): ApiResult {
        val code = conn.responseCode
        val stream = if (code in 200..299) conn.inputStream else (conn.errorStream ?: conn.inputStream)
        val text = stream?.bufferedReader()?.use { it.readText() }.orEmpty()
        conn.disconnect()
        val json = try { JSONObject(text) } catch (_: Exception) { JSONObject() }
        val ok = code in 200..299 && json.optBoolean("ok", false)
        val err = json.optString("error", if (ok) "" else "Permintaan gagal ($code)")
        return ApiResult(ok, code, json, err)
    }
}
