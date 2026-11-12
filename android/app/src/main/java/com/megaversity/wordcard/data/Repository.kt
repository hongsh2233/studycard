package com.megaversity.wordcard.data

import kotlinx.serialization.encodeToString
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.put
import kotlinx.serialization.json.putJsonArray

/** 앱 API(설계서 24장) — 화면은 이것만 부른다 */
class Repository(private val api: ApiClient, private val session: SessionStore) {

    private inline fun <reified T> String.parse(): T = AppJson.decodeFromString(this)

    // 인증(5장)
    suspend fun login(email: String, password: String, remember: Boolean): AppUser {
        val body = buildJsonObject { put("email", email.trim()); put("password", password); put("remember", remember) }
        val res = api.post("auth/login", body.toString()).parse<AuthResponse>()
        session.token = res.token
        session.user = res.user
        return res.user
    }

    suspend fun signup(email: String, password: String, confirm: String, nickname: String): AppUser {
        val body = buildJsonObject {
            put("email", email.trim()); put("password", password); put("password_confirmation", confirm)
            put("nickname", nickname.trim()); put("terms_agreed", true); put("privacy_agreed", true)
        }
        val res = api.post("auth/signup", body.toString()).parse<AuthResponse>()
        session.token = res.token
        session.user = res.user
        return res.user
    }

    suspend fun forgotPassword(email: String): String =
        api.post("auth/forgot-password", buildJsonObject { put("email", email.trim()) }.toString()).parse<MessageResponse>().message.orEmpty()

    suspend fun logout() {
        runCatching { api.post("auth/logout") }
        session.clear()
    }

    suspend fun withdraw() {
        api.delete("me")
        session.clear()
    }

    suspend fun me(): AppUser = api.get("me").parse<UserResponse>().user.also { session.user = it }

    // 설정(12장)
    suspend fun preferences(): Preferences = api.get("me/preferences").parse<PreferencesResponse>().preferences.also { session.preferences = it }

    suspend fun updatePreferences(changes: Map<String, Any?>): Preferences {
        val body = buildJsonObject { changes.forEach { (k, v) -> put(k, v.toJson()) } }
        return api.put("me/preferences", body.toString()).parse<PreferencesResponse>().preferences.also { session.preferences = it }
    }

    // 온보딩(6장)
    suspend fun onboarding(answers: Map<String, Any?>): OnboardingResponse {
        val body = buildJsonObject { answers.forEach { (k, v) -> put(k, v.toJson()) } }
        return api.post("me/onboarding", body.toString()).parse<OnboardingResponse>().also {
            session.user = it.user
            session.preferences = it.preferences
        }
    }

    // 학습(7·8·9장)
    suspend fun today(): Today = api.get("study/today").parse()

    suspend fun startSession(mode: String = "today", wordIds: List<Long> = emptyList()): SessionInfo {
        val body = buildJsonObject {
            put("mode", mode)
            if (wordIds.isNotEmpty()) putJsonArray("word_ids") { wordIds.forEach { add(JsonPrimitive(it)) } }
        }
        return api.post("study/sessions", body.toString()).parse<SessionResponse>().session
    }

    suspend fun nextCard(sessionId: Long): NextCardResponse = api.get("study/sessions/$sessionId/next").parse()

    suspend fun rate(sessionId: Long, wordId: Long, rating: String): RateResponse =
        api.post("study/sessions/$sessionId/review", buildJsonObject { put("word_id", wordId); put("rating", rating) }.toString()).parse()

    suspend fun complete(sessionId: Long): CompleteResponse = api.post("study/sessions/$sessionId/complete").parse()

    suspend fun due(): DueResponse = api.get("review/due").parse()

    // 테스트(10장)
    suspend fun startQuiz(type: String): SessionInfo = api.post("quiz/sessions", buildJsonObject { put("type", type) }.toString()).parse<SessionResponse>().session

    suspend fun nextQuestion(sessionId: Long): QuizNextResponse = api.get("quiz/sessions/$sessionId/next").parse()

    suspend fun answer(sessionId: Long, wordId: Long, answer: String): QuizAnswerResponse =
        api.post("quiz/sessions/$sessionId/answer", buildJsonObject { put("word_id", wordId); put("answer", answer) }.toString()).parse()

    suspend fun completeQuiz(sessionId: Long): QuizResult = api.post("quiz/sessions/$sessionId/complete").parse<QuizCompleteResponse>().result

    // 통계(11장)
    suspend fun statsToday(): StatsToday = api.get("stats/today").parse()
    suspend fun statsWeek(): StatsWeek = api.get("stats/week").parse()
    suspend fun weakWords(): List<WeakWord> = api.get("stats/weak-words").parse<WeakWordsResponse>().words

    suspend fun notices(): List<Notice> = api.get("notices").parse<NoticesResponse>().data

    /** 조회 이벤트(많이 본 단어·예문 통계) — 실패해도 학습은 계속 */
    suspend fun logViews(events: List<Pair<String, Long>>) {
        if (events.isEmpty()) return
        val body = buildJsonObject {
            putJsonArray("events") { events.forEach { (type, id) -> add(buildJsonObject { put("type", type); put("word_id", id) }) } }
        }
        runCatching { api.post("study-logs", body.toString()) }
    }

    // 잠금화면
    suspend fun lockCards(limit: Int = 30): LockCardsResponse = api.get("lock/cards?limit=$limit").parse()

    suspend fun sendLockAnswers(answers: List<LockAnswer>) {
        if (answers.isEmpty()) return
        api.post("lock/answers", "{\"answers\":${AppJson.encodeToString(answers)}}")
    }

    private fun Any?.toJson() = when (this) {
        null -> kotlinx.serialization.json.JsonNull
        is Boolean -> JsonPrimitive(this)
        is Number -> JsonPrimitive(this)
        else -> JsonPrimitive(toString())
    }
}
