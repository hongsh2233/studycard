package com.megaversity.wordcard.ui.components

import android.content.Context
import android.speech.tts.TextToSpeech
import androidx.compose.runtime.mutableStateOf
import java.util.Locale

/**
 * 기기 내장 음성(TTS) — 발음 파일이 없을 때 대신 읽는다(설계서 25장 "발음 URL 없음 → TTS fallback").
 * 서버 비용 0, 인터넷 없이도 동작(잠금화면 포함). 휴대폰마다 목소리·품질이 다를 수 있다.
 * 미국 = Locale.US, 영국 = Locale.UK. 40~70대 대상이라 조금 천천히(0.9배).
 */
object DeviceTts {
    private var tts: TextToSpeech? = null
    private var ready = false
    private val pending = mutableListOf<() -> Unit>()

    /** 기기에 해당 영어 음성이 있는지(초기화 뒤 채워짐) — 화면이 다시 그려지도록 상태로 둔다 */
    val available = mutableStateOf(mapOf("us" to false, "uk" to false))

    fun init(context: Context) {
        if (tts != null) return
        tts = TextToSpeech(context.applicationContext) { status ->
            ready = status == TextToSpeech.SUCCESS
            if (ready) {
                available.value = mapOf("us" to isOk(Locale.US), "uk" to isOk(Locale.UK))
                tts?.setSpeechRate(0.9f)
                pending.toList().forEach { it() }
            }
            pending.clear()
        }
    }

    private fun isOk(locale: Locale): Boolean {
        val r = tts?.isLanguageAvailable(locale) ?: return false
        return r >= TextToSpeech.LANG_AVAILABLE
    }

    /** accent: "us" | "uk" */
    fun speak(text: String, accent: String) {
        val run: () -> Unit = {
            tts?.let { t ->
                t.language = if (accent == "uk") Locale.UK else Locale.US
                t.speak(text, TextToSpeech.QUEUE_FLUSH, null, "word")
            }
        }
        if (ready) run() else pending.add(run)
    }

    fun stop() {
        tts?.stop()
    }
}
