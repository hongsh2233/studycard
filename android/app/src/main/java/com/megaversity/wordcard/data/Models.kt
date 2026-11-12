package com.megaversity.wordcard.data

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable

// 서버(/api/v1) 응답 모양 — backend/app/Http/Controllers/Api/App 와 짝을 맞춘다.

@Serializable
data class AppUser(
    val id: Long,
    val email: String,
    val nickname: String? = null,
    val provider: String = "email",
    val level: String? = null,
    @SerialName("course_id") val courseId: Long? = null,
    val onboarded: Boolean = false,
)

@Serializable
data class AuthResponse(val user: AppUser, val token: String)

@Serializable
data class UserResponse(val user: AppUser)

@Serializable
data class Preferences(
    @SerialName("daily_goal") val dailyGoal: Int = 10,
    @SerialName("definition_mode") val definitionMode: String = "ko",
    @SerialName("pronunciation_mode") val pronunciationMode: String = "us",
    @SerialName("font_size") val fontSize: String = "normal",
    @SerialName("notification_time") val notificationTime: String? = null,
    @SerialName("reduce_motion") val reduceMotion: Boolean = false,
    @SerialName("auto_play_audio") val autoPlayAudio: Boolean = true,
    @SerialName("lock_screen_enabled") val lockScreenEnabled: Boolean = false,
    val region: String? = null,
    @SerialName("can_change_definition_mode") val canChangeDefinitionMode: Boolean = true,
    @SerialName("can_change_pronunciation_mode") val canChangePronunciationMode: Boolean = true,
)

@Serializable
data class PreferencesResponse(val preferences: Preferences, val message: String? = null)

@Serializable
data class CourseBrief(val id: Long, val title: String, val level: String? = null)

@Serializable
data class OnboardingResponse(val user: AppUser, val preferences: Preferences, val course: CourseBrief? = null, val today: Today)

/** 오늘학습 홈(설계서 7장) */
@Serializable
data class Today(
    val state: String = "not_started",        // not_started / in_progress / completed
    val cta: String = "오늘 학습 시작",
    val goal: Int = 10,
    val done: Int = 0,
    @SerialName("remaining_words") val remainingWords: Int = 0,
    @SerialName("remaining_minutes") val remainingMinutes: Int = 0,
    @SerialName("review_due") val reviewDue: Int = 0,
    @SerialName("new_words") val newWords: Int = 0,
    @SerialName("extra_review_available") val extraReviewAvailable: Int = 0,
    @SerialName("streak_days") val streakDays: Int = 0,
    @SerialName("yesterday_accuracy") val yesterdayAccuracy: Int? = null,
    /** 지금 어울리는 단어(상황별 노출) */
    @SerialName("context_words") val contextWords: List<ContextWord> = emptyList(),
    val context: TodayContext? = null,
)

@Serializable
data class SessionInfo(
    val id: Long,
    val total: Int = 0,
    @SerialName("new_count") val newCount: Int = 0,
    @SerialName("review_count") val reviewCount: Int = 0,
    @SerialName("correct_count") val correctCount: Int = 0,
    @SerialName("wrong_count") val wrongCount: Int = 0,
    @SerialName("quiz_type") val quizType: String? = null,
)

@Serializable
data class SessionResponse(val session: SessionInfo, val message: String? = null)

@Serializable
data class CardFront(
    val word: String,
    @SerialName("part_of_speech") val partOfSpeech: String? = null,
    @SerialName("pronunciation_text") val pronunciationText: String? = null,
    @SerialName("audio_us") val audioUs: String? = null,
    @SerialName("audio_uk") val audioUk: String? = null,
    @SerialName("example_blank") val exampleBlank: String? = null,
)

@Serializable
data class CardBack(
    val word: String,
    @SerialName("meaning_ko") val meaningKo: String? = null,
    @SerialName("definition_en") val definitionEn: String? = null,
    @SerialName("example_en") val exampleEn: String? = null,
    @SerialName("example_ko") val exampleKo: String? = null,
    @SerialName("image_url") val imageUrl: String? = null,
)

/** 학습 카드(설계서 8장) — 앞면/뒷면은 서버가 뜻 표시·발음 모드를 이미 적용해서 준다 */
@Serializable
data class Card(
    val id: Long,
    val front: CardFront,
    val back: CardBack,
    @SerialName("definition_mode") val definitionMode: String = "ko",
    @SerialName("pronunciation_mode") val pronunciationMode: String = "us",
    val kind: String? = null,
    /** 발음 음성 방식(고객 설정): device 휴대폰 음성 · file_first 파일 우선 · file_only 파일만 */
    @SerialName("audio_source") val audioSource: String = "device",
    /** 상황 꼬리표(time:morning, weather:rain, holiday:chuseok …) */
    val contexts: List<String> = emptyList(),
)

@Serializable
data class NextCardResponse(val card: Card? = null, val done: Boolean = false, val session: SessionInfo)

@Serializable
data class StateBrief(val status: String, @SerialName("next_review_at") val nextReviewAt: String? = null)

@Serializable
data class RateResponse(val state: StateBrief, val session: SessionInfo)

@Serializable
data class CompleteResult(val learned: Int = 0, val correct: Int = 0, @SerialName("streak_days") val streakDays: Int = 0)

@Serializable
data class NextAction(val action: String, val label: String)

@Serializable
data class CompleteResponse(val result: CompleteResult, val next: NextAction)

@Serializable
data class WordBrief(val id: Long, val word: String, @SerialName("meaning_ko") val meaningKo: String? = null)

@Serializable
data class DueResponse(val count: Int, val words: List<WordBrief> = emptyList())

// 테스트(10장)
@Serializable
data class QuizOption(val id: Long, val label: String? = null)

@Serializable
data class QuizQuestion(
    val type: String,
    @SerialName("word_id") val wordId: Long,
    val prompt: String? = null,
    @SerialName("part_of_speech") val partOfSpeech: String? = null,
    val options: List<QuizOption> = emptyList(),
    val length: Int? = null,
    val hint: String? = null,
)

@Serializable
data class QuizNextResponse(val question: QuizQuestion? = null, val done: Boolean = false, val session: SessionInfo)

@Serializable
data class QuizAnswerInfo(val word: String, @SerialName("meaning_ko") val meaningKo: String? = null, @SerialName("example_en") val exampleEn: String? = null)

@Serializable
data class QuizAnswerResponse(val correct: Boolean, val answer: QuizAnswerInfo, val session: SessionInfo)

@Serializable
data class QuizResult(val total: Int = 0, val correct: Int = 0, val wrong: Int = 0, val accuracy: Int = 0)

@Serializable
data class QuizCompleteResponse(val result: QuizResult)

// 통계(11장)
@Serializable
data class StatsToday(val learned: Int = 0, val reviewed: Int = 0, val accuracy: Int? = null, @SerialName("study_seconds") val studySeconds: Int = 0)

@Serializable
data class DayCount(val date: String, val words: Int)

@Serializable
data class VsLastWeek(val words: Int = 0, val accuracy: Int? = null)

@Serializable
data class StatsWeek(
    val days: List<DayCount> = emptyList(),
    @SerialName("study_days") val studyDays: Int = 0,
    @SerialName("total_words") val totalWords: Int = 0,
    val accuracy: Int? = null,
    @SerialName("streak_days") val streakDays: Int = 0,
    @SerialName("longest_streak_days") val longestStreakDays: Int = 0,
    @SerialName("vs_last_week") val vsLastWeek: VsLastWeek = VsLastWeek(),
)

@Serializable
data class WeakWord(val id: Long, val word: String, @SerialName("meaning_ko") val meaningKo: String? = null, @SerialName("wrong_rate") val wrongRate: Int = 0)

@Serializable
data class WeakWordsResponse(val words: List<WeakWord> = emptyList())

@Serializable
data class Notice(val id: Long, val title: String, val body: String, @SerialName("is_popup") val isPopup: Boolean = false)

@Serializable
data class NoticesResponse(val data: List<Notice> = emptyList())

// 잠금화면
@Serializable
data class LockCardsResponse(val cards: List<Card> = emptyList(), val preferences: Preferences, val context: LockContext = LockContext())

/** 지금 상황(시간대 제외 — 시간대는 기기 시각으로) + 상황 단어를 보여 줄 비율 */
@Serializable
data class LockContext(val keys: List<String> = emptyList(), val labels: List<String> = emptyList(), val ratio: Int = 0)

@Serializable
data class LockAnswer(@SerialName("word_id") val wordId: Long, val known: Boolean, @SerialName("answered_at") val answeredAt: String)

@Serializable
data class MessageResponse(val message: String? = null)

@Serializable
data class ContextWord(val id: Long, val word: String, @SerialName("meaning_ko") val meaningKo: String? = null, val reason: String = "")

@Serializable
data class WeatherNow(@SerialName("region_name") val regionName: String = "", val temperature: Double = 0.0)

@Serializable
data class TodayContext(val labels: List<String> = emptyList(), val weather: WeatherNow? = null)
