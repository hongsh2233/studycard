package com.megaversity.wordcard.data

import android.content.Context
import com.megaversity.wordcard.BuildConfig
import kotlinx.serialization.encodeToString

/** 로그인 토큰 · 회원 · 설정 · (개발용) 서버 주소 — 기기 안에만 저장 */
class SessionStore(context: Context) {
    private val prefs = context.getSharedPreferences("session", Context.MODE_PRIVATE)

    var token: String?
        get() = prefs.getString("token", null)
        set(v) = prefs.edit().putString("token", v).apply()

    /** 개발 빌드에서만 바꿀 수 있는 서버 주소 */
    var baseUrl: String
        get() = (if (BuildConfig.DEBUG) prefs.getString("base_url", null) else null) ?: BuildConfig.API_BASE_URL
        set(v) = prefs.edit().putString("base_url", v.trim().ifEmpty { null }).apply()

    var user: AppUser?
        get() = prefs.getString("user", null)?.let { runCatching { AppJson.decodeFromString<AppUser>(it) }.getOrNull() }
        set(v) = prefs.edit().putString("user", v?.let { AppJson.encodeToString(it) }).apply()

    var preferences: Preferences
        get() = prefs.getString("preferences", null)?.let { runCatching { AppJson.decodeFromString<Preferences>(it) }.getOrNull() } ?: Preferences()
        set(v) = prefs.edit().putString("preferences", AppJson.encodeToString(v)).apply()

    var dismissedNotices: Set<String>
        get() = prefs.getStringSet("dismissed_notices", emptySet()) ?: emptySet()
        set(v) = prefs.edit().putStringSet("dismissed_notices", v).apply()

    val isLoggedIn get() = token != null

    fun clear() {
        val url = prefs.getString("base_url", null)
        prefs.edit().clear().putString("base_url", url).apply()
    }

    /** 서버가 APP_URL=localhost로 만든 파일 주소를 기기에서 열 수 있게 API 주소의 호스트로 바꾼다(개발 환경) */
    fun fileUrl(url: String?): String? {
        if (url == null) return null
        val api = android.net.Uri.parse(baseUrl)
        val u = android.net.Uri.parse(url)
        return if (u.host == "localhost" || u.host == "127.0.0.1") {
            u.buildUpon().encodedAuthority(api.encodedAuthority).scheme(api.scheme).build().toString()
        } else url
    }
}
