package com.megaversity.wordcard.ui.study

import android.widget.Toast
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import com.megaversity.wordcard.app
import com.megaversity.wordcard.data.Card
import com.megaversity.wordcard.data.CompleteResponse
import com.megaversity.wordcard.data.SessionInfo
import com.megaversity.wordcard.ui.LocalAppState
import com.megaversity.wordcard.ui.components.AppCard
import com.megaversity.wordcard.ui.components.EmptyBox
import com.megaversity.wordcard.ui.components.ErrorBox
import com.megaversity.wordcard.ui.components.Loading
import com.megaversity.wordcard.ui.components.PrimaryButton
import com.megaversity.wordcard.ui.components.SecondaryButton
import com.megaversity.wordcard.ui.components.WordCardView
import com.megaversity.wordcard.ui.components.rememberAudioPlayer
import com.megaversity.wordcard.ui.theme.C
import com.megaversity.wordcard.ui.userMessage
import kotlinx.coroutines.launch

/** 평가 4버튼(8.3) — 다시 · 어려움 · 알겠음 · 쉬움 → AGAIN | HARD | GOOD | EASY */
private val RATINGS = listOf(
    Triple("again", "다시", C.Error),
    Triple("hard", "어려움", C.Warning),
    Triple("good", "알겠음", C.Primary),
    Triple("easy", "쉬움", C.Success),
)

/**
 * 학습 세션(설계서 8·28장) — 세션 생성 → 복습 우선 큐 → 신규 단어 → 평가 저장 → 복습 일정 계산 → 통계 반영.
 * 중간에 나가도 오늘 세션은 남아 "이어하기"로 이어진다. 스와이프 없이 버튼이 기본(8.4).
 */
@Composable
fun StudyScreen(mode: String, wordIds: List<Long>, onClose: () -> Unit, onExtraReview: () -> Unit) {
    val state = LocalAppState.current
    val ctx = LocalContext.current
    val repo = state.app.repo
    val scope = rememberCoroutineScope()
    val player = rememberAudioPlayer()
    var session by remember { mutableStateOf<SessionInfo?>(null) }
    var card by remember { mutableStateOf<Card?>(null) }
    var revealed by remember { mutableStateOf(false) }
    var position by remember { mutableStateOf(0) }
    var done by remember { mutableStateOf<CompleteResponse?>(null) }
    var empty by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    var busy by remember { mutableStateOf(false) }
    var attempt by remember { mutableStateOf(0) }

    suspend fun loadNext(s: SessionInfo) {
        val next = repo.nextCard(s.id)
        session = next.session
        if (next.done || next.card == null) {
            done = repo.complete(s.id)
            com.megaversity.wordcard.lock.LockSyncWorker.syncNow(ctx) // 잠금화면 카드도 새 복습 일정으로
        } else {
            card = next.card
            revealed = false
            position = next.session.newCount + next.session.reviewCount + 1
            repo.logViews(listOf("view" to next.card.id))
        }
    }

    LaunchedEffect(attempt) {
        error = null
        runCatching {
            val s = repo.startSession(mode, wordIds)
            session = s
            if (s.total == 0) empty = true else loadNext(s)
        }.onFailure { error = it.userMessage() }
    }

    // 자동 음성 재생(12.4)
    LaunchedEffect(card?.id) {
        val c = card ?: return@LaunchedEffect
        if (state.prefs.autoPlayAudio) {
            // 발음 정책이 영국식이면 영국, 아니면 미국. 파일이 없으면 기기 음성으로
            val accent = if (c.pronunciationMode == "uk") "uk" else "us"
            val url = if (accent == "uk") c.front.audioUk else c.front.audioUs
            player.play(url?.let { ctx.app.session.fileUrl(it) }, c.front.word, accent, allowDevice = c.audioSource != "file_only")
        }
    }

    Column(Modifier.fillMaxSize().safeDrawingPadding()) {
        Row(Modifier.fillMaxWidth().padding(horizontal = 12.dp, vertical = 4.dp), verticalAlignment = Alignment.CenterVertically) {
            TextButton(onClick = onClose, modifier = Modifier.heightIn(min = 48.dp)) { Text("✕ 그만하기", color = C.Text2, style = MaterialTheme.typography.bodyLarge) }
            Text(
                session?.let { if (done == null && card != null) "$position / ${it.total}" else "" } ?: "",
                style = MaterialTheme.typography.titleMedium, modifier = Modifier.weight(1f).padding(end = 12.dp),
                textAlign = androidx.compose.ui.text.style.TextAlign.End,
            )
        }
        session?.let { s ->
            if (s.total > 0 && done == null) LinearProgressIndicator(
                progress = { ((position - 1).toFloat() / s.total).coerceIn(0f, 1f) }, color = C.Primary, trackColor = C.PrimarySoft,
                modifier = Modifier.fillMaxWidth().padding(horizontal = 22.dp),
            )
        }
        Column(Modifier.weight(1f).verticalScroll(rememberScrollState()).padding(horizontal = 22.dp, vertical = 16.dp), verticalArrangement = Arrangement.spacedBy(16.dp)) {
            when {
                error != null -> ErrorBox(error!!, { attempt++ })
                empty -> AppCard { EmptyBox("지금 학습할 단어가 없어요", if (mode == "review") "복습할 때가 된 단어가 없습니다." else "오늘 할 학습을 모두 마쳤어요.", "홈으로" to onClose) }
                done != null -> Completion(done!!, onClose, onExtraReview)
                card == null -> Loading(Modifier.fillMaxWidth().heightIn(min = 300.dp))
                else -> {
                    val c = card!!
                    WordCardView(c, revealed, player, onAudioError = { Toast.makeText(ctx, "발음을 재생할 수 없습니다.", Toast.LENGTH_SHORT).show() })
                    if (!revealed) {
                        PrimaryButton("뜻 보기", {
                            revealed = true
                            scope.launch { repo.logViews(listOf("example_view" to c.id)) }
                        })
                    } else {
                        Text("얼마나 잘 알았나요?", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            RATINGS.forEach { (code, label, color) ->
                                Button(
                                    onClick = {
                                        busy = true
                                        scope.launch {
                                            runCatching { repo.rate(session!!.id, c.id, code); loadNext(session!!) }.onFailure { error = it.userMessage() }
                                            busy = false
                                        }
                                    },
                                    enabled = !busy,
                                    modifier = Modifier.weight(1f).heightIn(min = 60.dp).semantics { contentDescription = "$label — ${c.front.word}" },
                                    shape = RoundedCornerShape(14.dp),
                                    colors = ButtonDefaults.buttonColors(containerColor = color, contentColor = Color.White),
                                    contentPadding = androidx.compose.foundation.layout.PaddingValues(4.dp),
                                ) { Text(label, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold) }
                            }
                        }
                    }
                }
            }
        }
    }
}

/** 완료(27장 E) — 결과 숫자 3개만 크게 + 다음 행동 1개 */
@Composable
private fun Completion(r: CompleteResponse, onClose: () -> Unit, onExtraReview: () -> Unit) {
    Column(Modifier.fillMaxWidth().padding(top = 24.dp), horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(20.dp)) {
        Text("오늘 학습 완료!", style = MaterialTheme.typography.headlineMedium, color = C.Success)
        Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
            Num("학습", "${r.result.learned}", Modifier.weight(1f))
            Num("정답", "${r.result.correct}", Modifier.weight(1f))
            Num("연속", "${r.result.streakDays}일", Modifier.weight(1f))
        }
        if (r.next.action == "extra_review") {
            PrimaryButton(r.next.label, onExtraReview)
            SecondaryButton("홈으로", onClose)
        } else PrimaryButton("홈으로", onClose)
    }
}

@Composable
private fun Num(label: String, value: String, modifier: Modifier) {
    AppCard(modifier) {
        Text(label, style = MaterialTheme.typography.bodySmall)
        Text(value, style = MaterialTheme.typography.headlineMedium)
    }
}
