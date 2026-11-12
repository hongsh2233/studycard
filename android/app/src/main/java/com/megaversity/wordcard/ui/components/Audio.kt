package com.megaversity.wordcard.ui.components

import android.media.AudioAttributes
import android.media.MediaPlayer
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.PlayArrow
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Icon
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.remember
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.unit.dp
import com.megaversity.wordcard.app
import com.megaversity.wordcard.ui.theme.C

/**
 * 발음 재생 — ① 미리 만들어 저장한 발음 파일(서버) ② 없거나 재생 실패면 기기 내장 음성(DeviceTts).
 * 서버에서 매번 음성을 만들지 않는다(CLAUDE.md 비용 원칙).
 */
class AudioPlayer {
    private var player: MediaPlayer? = null
    private var allowDevice = true

    /** url이 있으면 파일, 없으면(또는 실패하면) 기기 음성으로 word를 읽는다 */
    fun play(url: String?, word: String, accent: String, onError: () -> Unit = {}, allowDevice: Boolean = true) {
        this.allowDevice = allowDevice
        stop()
        if (url == null) {
            speakOrFail(word, accent, onError)
            return
        }
        player = MediaPlayer().apply {
            setAudioAttributes(AudioAttributes.Builder().setContentType(AudioAttributes.CONTENT_TYPE_SPEECH).setUsage(AudioAttributes.USAGE_MEDIA).build())
            setOnPreparedListener { it.start() }
            setOnErrorListener { _, _, _ -> speakOrFail(word, accent, onError); true }
            setOnCompletionListener { it.release(); if (player === it) player = null }
            runCatching { setDataSource(url); prepareAsync() }.onFailure { speakOrFail(word, accent, onError) }
        }
    }

    private fun speakOrFail(word: String, accent: String, onError: () -> Unit) {
        if (allowDevice && DeviceTts.available.value[accent] == true) DeviceTts.speak(word, accent) else onError()
    }

    fun stop() {
        player?.runCatching { stop(); release() }
        player = null
        DeviceTts.stop()
    }
}

@Composable
fun rememberAudioPlayer(): AudioPlayer {
    val ctx = LocalContext.current
    val p = remember { DeviceTts.init(ctx); AudioPlayer() }
    DisposableEffect(Unit) { onDispose { p.stop() } }
    return p
}

/**
 * 미국/영국 발음 버튼 — 접근성 라벨 "미국 발음 듣기"·"영국 발음 듣기"(3.8).
 * 발음 파일도 기기 음성도 없을 때만 버튼 비활성(25장).
 */
@Composable
fun PronunciationButtons(word: String, us: String?, uk: String?, mode: String, player: AudioPlayer, onError: () -> Unit = {}, source: String = "device") {
    // 고객 설정: file_only면 휴대폰 음성으로 대신 읽지 않는다
    val allowDevice = source != "file_only"
    val ctx = LocalContext.current
    val device = DeviceTts.available.value
    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
        listOf(Triple("미국", us, "us"), Triple("영국", uk, "uk")).forEach { (label, url, code) ->
            if (mode == "both" || mode == code) {
                val usable = url != null || (allowDevice && device[code] == true)
                OutlinedButton(
                    onClick = { player.play(url?.let { ctx.app.session.fileUrl(it) }, word, code, onError, allowDevice) },
                    enabled = usable,
                    shape = RoundedCornerShape(12.dp),
                    modifier = Modifier.heightIn(min = 48.dp).semantics { contentDescription = "$label 발음 듣기" + if (!usable) " (음성 없음)" else "" },
                    colors = ButtonDefaults.outlinedButtonColors(contentColor = C.Primary),
                ) {
                    Icon(Icons.Filled.PlayArrow, contentDescription = null)
                    Text(" $label")
                }
            }
        }
    }
}
