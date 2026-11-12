package com.megaversity.wordcard

import com.megaversity.wordcard.data.AppJson
import com.megaversity.wordcard.data.LockCardsResponse
import com.megaversity.wordcard.data.NextCardResponse
import com.megaversity.wordcard.data.OnboardingResponse
import com.megaversity.wordcard.data.QuizNextResponse
import com.megaversity.wordcard.data.StatsWeek
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

/** 서버(라라벨) 응답 모양을 그대로 넣어 앱 모델이 읽히는지 — 칸 이름이 어긋나면 여기서 깨진다 */
class ModelsTest {
    private val card = """
        {"id":3,"front":{"word":"abandon","part_of_speech":"verb","pronunciation_text":null,"audio_us":"http://localhost:8000/storage/audio/3/us.mp3","audio_uk":null,"example_blank":"He had to ______ the car."},
         "back":{"word":"abandon","meaning_ko":"버리다 · 포기하다","definition_en":"to leave something completely","example_en":"He had to abandon the car.","example_ko":"그는 차를 버려야 했다."},
         "definition_mode":"ko_en","pronunciation_mode":"both","kind":"new"}
    """.trimIndent()

    private val prefs = """{"daily_goal":10,"definition_mode":"ko_en","pronunciation_mode":"both","font_size":"normal","notification_time":"20:00","reduce_motion":false,"auto_play_audio":true,"lock_screen_enabled":true,"can_change_definition_mode":false,"can_change_pronunciation_mode":true}"""

    @Test
    fun nextCard() {
        val r = AppJson.decodeFromString<NextCardResponse>("""{"card":$card,"done":false,"session":{"id":7,"new_count":0,"review_count":0,"correct_count":0,"wrong_count":0,"started_at":"2026-11-12T08:00:00Z","completed_at":null,"total":10}}""")
        assertEquals("abandon", r.card!!.front.word)
        assertEquals("He had to ______ the car.", r.card!!.front.exampleBlank)
        assertNull(r.card!!.front.audioUk)
        assertEquals(10, r.session.total)
    }

    @Test
    fun onboardingAndPreferences() {
        val r = AppJson.decodeFromString<OnboardingResponse>(
            """{"user":{"id":1,"email":"a@example.com","nickname":"영희","provider":"email","level":"A1","course_id":2,"created_at":"x","onboarded":true},
               "preferences":$prefs,"course":{"id":2,"title":"왕초보","level":"A1"},
               "today":{"state":"not_started","cta":"오늘 학습 시작","goal":10,"done":0,"remaining_words":10,"remaining_minutes":5,"review_due":0,"new_words":10,"extra_review_available":0,"streak_days":0,"yesterday_accuracy":null,"open_session_id":null}}""",
        )
        assertTrue(r.user.onboarded)
        assertFalse(r.preferences.canChangeDefinitionMode)
        assertTrue(r.preferences.lockScreenEnabled)
        assertEquals(5, r.today.remainingMinutes)
    }

    @Test
    fun quizAndStatsAndLock() {
        val q = AppJson.decodeFromString<QuizNextResponse>(
            """{"question":{"type":"choice","word_id":3,"prompt":"abandon","part_of_speech":"verb","options":[{"id":3,"label":"버리다"},{"id":4,"label":"안녕"}]},"done":false,"session":{"id":9,"quiz_type":"choice","correct_count":0,"wrong_count":0,"completed_at":null,"total":10}}""",
        )
        assertEquals(2, q.question!!.options.size)
        val w = AppJson.decodeFromString<StatsWeek>("""{"days":[{"date":"2026-11-06","words":0}],"study_days":1,"total_words":4,"accuracy":75,"streak_days":1,"longest_streak_days":3,"vs_last_week":{"words":4,"accuracy":null}}""")
        assertEquals(3, w.longestStreakDays)
        val l = AppJson.decodeFromString<LockCardsResponse>("""{"cards":[$card],"preferences":$prefs,"fetched_at":"2026-11-12T08:00:00Z"}""")
        assertEquals(1, l.cards.size)
    }
}
