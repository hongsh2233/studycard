package com.megaversity.wordcard.ui.study

import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardCapitalization
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import com.megaversity.wordcard.data.QuizAnswerResponse
import com.megaversity.wordcard.data.QuizQuestion
import com.megaversity.wordcard.data.QuizResult
import com.megaversity.wordcard.data.SessionInfo
import com.megaversity.wordcard.ui.LocalAppState
import com.megaversity.wordcard.ui.components.AppCard
import com.megaversity.wordcard.ui.components.Badge
import com.megaversity.wordcard.ui.components.ErrorBox
import com.megaversity.wordcard.ui.components.Loading
import com.megaversity.wordcard.ui.components.PrimaryButton
import com.megaversity.wordcard.ui.components.SecondaryButton
import com.megaversity.wordcard.ui.theme.C
import com.megaversity.wordcard.ui.userMessage
import kotlinx.coroutines.launch

private val TITLES = mapOf("choice" to "뜻 맞추기", "spelling" to "스펠링 쓰기", "blank" to "문장 빈칸")

/**
 * 테스트(10장) — 선택 즉시 피드백. 정답·오답은 색 + 기호 + 글자로(3.8). 오답은 바로 복습 큐(RELEARNING).
 */
@Composable
fun QuizScreen(type: String, onClose: () -> Unit) {
    val repo = LocalAppState.current.app.repo
    val scope = rememberCoroutineScope()
    var session by remember { mutableStateOf<SessionInfo?>(null) }
    var question by remember { mutableStateOf<QuizQuestion?>(null) }
    var feedback by remember { mutableStateOf<QuizAnswerResponse?>(null) }
    var picked by remember { mutableStateOf<Long?>(null) }
    var typed by remember { mutableStateOf("") }
    var number by remember { mutableIntStateOf(0) }
    var result by remember { mutableStateOf<QuizResult?>(null) }
    var error by remember { mutableStateOf<String?>(null) }
    var attempt by remember { mutableIntStateOf(0) }

    suspend fun next(s: SessionInfo) {
        val n = repo.nextQuestion(s.id)
        session = n.session
        feedback = null
        picked = null
        typed = ""
        if (n.done || n.question == null) result = repo.completeQuiz(s.id) else { question = n.question; number++ }
    }

    LaunchedEffect(attempt) {
        error = null
        number = 0
        result = null
        runCatching { val s = repo.startQuiz(type); session = s; next(s) }.onFailure { error = it.userMessage() }
    }

    fun submit(answer: String, optionId: Long? = null) {
        val s = session ?: return
        val q = question ?: return
        picked = optionId
        scope.launch { runCatching { feedback = repo.answer(s.id, q.wordId, answer) }.onFailure { error = it.userMessage() } }
    }

    Column(Modifier.fillMaxSize().safeDrawingPadding().imePadding()) {
        Row(Modifier.fillMaxWidth().padding(horizontal = 12.dp), verticalAlignment = Alignment.CenterVertically) {
            TextButton(onClick = onClose, modifier = Modifier.heightIn(min = 48.dp)) { Text("✕ 그만하기", color = C.Text2, style = MaterialTheme.typography.bodyLarge) }
            Text("${TITLES[type]}  ${if (result == null && session != null) "$number / ${session!!.total}" else ""}", style = MaterialTheme.typography.titleMedium,
                modifier = Modifier.weight(1f).padding(end = 12.dp), textAlign = TextAlign.End)
        }
        Column(Modifier.weight(1f).verticalScroll(rememberScrollState()).padding(horizontal = 22.dp, vertical = 16.dp), verticalArrangement = Arrangement.spacedBy(16.dp)) {
            when {
                error != null -> { ErrorBox(error!!, { attempt++ }); SecondaryButton("닫기", onClose) }
                result != null -> {
                    val r = result!!
                    Text("테스트 끝!", style = MaterialTheme.typography.headlineMedium, color = C.Success)
                    AppCard {
                        Text("정답률", style = MaterialTheme.typography.bodySmall)
                        Text("${r.accuracy}%", style = MaterialTheme.typography.displayLarge, color = C.Primary)
                        Text("${r.total}문제 중 ${r.correct}개 정답", style = MaterialTheme.typography.bodyLarge)
                        if (r.wrong > 0) Text("틀린 ${r.wrong}개는 복습 목록에 넣었어요.", style = MaterialTheme.typography.bodyMedium, color = C.Text2)
                    }
                    PrimaryButton("한 번 더", { attempt++ })
                    SecondaryButton("닫기", onClose)
                }
                question == null -> Loading(Modifier.fillMaxWidth().heightIn(min = 300.dp))
                else -> {
                    val q = question!!
                    AppCard {
                        q.partOfSpeech?.let { Badge(it) }
                        Text(
                            when (q.type) { "spelling" -> "이 뜻의 영단어는?"; "blank" -> "빈칸에 들어갈 단어는?"; else -> "이 단어의 뜻은?" },
                            style = MaterialTheme.typography.bodySmall, modifier = Modifier.padding(top = 8.dp),
                        )
                        Text(q.prompt ?: "", style = if (q.type == "choice") MaterialTheme.typography.displayLarge else MaterialTheme.typography.titleLarge)
                        q.hint?.let { Text(it, style = MaterialTheme.typography.bodyMedium, color = C.Text2) }
                        if (q.type == "spelling" && q.length != null) Text("${q.length}글자", style = MaterialTheme.typography.bodySmall)
                    }
                    if (q.type == "spelling") {
                        OutlinedTextField(
                            typed, { typed = it }, label = { Text("영단어 입력") }, singleLine = true, enabled = feedback == null,
                            textStyle = MaterialTheme.typography.titleLarge,
                            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Ascii, capitalization = KeyboardCapitalization.None, autoCorrectEnabled = false),
                            modifier = Modifier.fillMaxWidth(),
                        )
                        if (feedback == null) PrimaryButton("확인", { submit(typed) }, enabled = typed.isNotBlank())
                    } else {
                        q.options.forEach { o ->
                            val f = feedback
                            val isAnswer = f != null && o.id == q.wordId
                            val isWrongPick = f != null && !f.correct && picked == o.id
                            OutlinedButton(
                                onClick = { submit(o.id.toString(), o.id) }, enabled = f == null,
                                modifier = Modifier.fillMaxWidth().heightIn(min = 60.dp), shape = RoundedCornerShape(14.dp),
                                border = BorderStroke(if (isAnswer || isWrongPick) 2.dp else 1.dp, when { isAnswer -> C.Success; isWrongPick -> C.Error; else -> C.Border }),
                            ) {
                                Text(
                                    (if (isAnswer) "✓ " else if (isWrongPick) "✕ " else "") + (o.label ?: ""),
                                    style = MaterialTheme.typography.titleMedium, color = when { isAnswer -> C.Success; isWrongPick -> C.Error; else -> C.Text },
                                    fontWeight = if (isAnswer) FontWeight.Bold else FontWeight.Normal,
                                )
                            }
                        }
                    }
                    feedback?.let { f ->
                        AppCard {
                            Text(if (f.correct) "✓ 정답이에요" else "✕ 아쉬워요", style = MaterialTheme.typography.titleLarge, color = if (f.correct) C.Success else C.Error)
                            Text("${f.answer.word} — ${f.answer.meaningKo ?: ""}", style = MaterialTheme.typography.bodyLarge, fontWeight = FontWeight.Bold)
                            f.answer.exampleEn?.let { Text(it, style = MaterialTheme.typography.bodyMedium, color = C.Text2) }
                        }
                        PrimaryButton(if (number >= (session?.total ?: 0)) "결과 보기" else "다음 문제", { scope.launch { runCatching { next(session!!) }.onFailure { error = it.userMessage() } } })
                    }
                }
            }
        }
    }
}
