package com.megaversity.wordcard.ui

import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.runtime.staticCompositionLocalOf
import com.megaversity.wordcard.WordCardApp
import com.megaversity.wordcard.data.ApiException
import com.megaversity.wordcard.data.AppUser
import com.megaversity.wordcard.data.Preferences

/** 앱 전체가 보는 상태 — 로그인 회원 · 설정(글자 크기·모션) · 로그인 풀림 안내 */
class AppState(val app: WordCardApp) {
    var user by mutableStateOf(app.session.user)
    var prefs by mutableStateOf(app.session.preferences)
    var authMessage by mutableStateOf<String?>(null)

    fun signedIn(u: AppUser) {
        user = u
        authMessage = null
    }

    fun updatePrefs(p: Preferences) {
        prefs = p
    }

    fun signedOut(message: String? = null) {
        user = null
        authMessage = message
    }
}

val LocalAppState = staticCompositionLocalOf<AppState> { error("AppState 없음") }

/** 불러오기 상태(로딩 · 성공 · 오류+다시시도 — 21장 공통 UI) */
sealed interface Load<out T> {
    data object Loading : Load<Nothing>
    data class Ok<T>(val value: T) : Load<T>
    data class Err(val message: String) : Load<Nothing>
}

class Loader<T>(val state: Load<T>, val reload: () -> Unit)

@Composable
fun <T> rememberLoad(vararg keys: Any?, block: suspend () -> T): Loader<T> {
    var tick by remember { mutableIntStateOf(0) }
    var state by remember(*keys) { mutableStateOf<Load<T>>(Load.Loading) }
    LaunchedEffect(*keys, tick) {
        state = Load.Loading
        state = try {
            Load.Ok(block())
        } catch (e: ApiException) {
            Load.Err(e.message ?: "불러오지 못했습니다.")
        }
    }
    return Loader(state) { tick++ }
}

fun Throwable.userMessage() = (this as? ApiException)?.message ?: "잠시 후 다시 시도해 주세요."
