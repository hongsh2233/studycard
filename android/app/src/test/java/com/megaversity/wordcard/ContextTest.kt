package com.megaversity.wordcard

import com.megaversity.wordcard.data.AppJson
import com.megaversity.wordcard.data.LockCardsResponse
import com.megaversity.wordcard.data.Today
import com.megaversity.wordcard.lock.LockCardStore
import org.junit.Assert.assertEquals
import org.junit.Test
import java.time.LocalTime

/** 상황별 노출 — 시간대 구간은 서버(ContextService::timeKey)와 같아야 한다 */
class ContextTest {
    @Test
    fun timeBuckets() {
        mapOf(
            "04:59" to "time:night", "05:00" to "time:morning", "10:59" to "time:morning", "11:00" to "time:afternoon",
            "16:59" to "time:afternoon", "17:00" to "time:evening", "20:59" to "time:evening", "21:00" to "time:night", "00:30" to "time:night",
        ).forEach { (t, key) -> assertEquals(t, key, LockCardStore.timeKey(LocalTime.parse(t))) }
        assertEquals(5, LockCardStore.weight("holiday:chuseok"))
        assertEquals(4, LockCardStore.weight("weather:rain"))
    }

    @Test
    fun parsesContextFields() {
        val lock = AppJson.decodeFromString<LockCardsResponse>(
            """{"cards":[{"id":1,"front":{"word":"umbrella"},"back":{"word":"umbrella"},"contexts":["weather:rain"]}],
               "preferences":{"region":"busan"},"context":{"keys":["season:winter","weather:rain"],"labels":["겨울","비"],"ratio":30,"weather":{"region":"busan"}}}""",
        )
        assertEquals(listOf("weather:rain"), lock.cards[0].contexts)
        assertEquals(30, lock.context.ratio)
        assertEquals("busan", lock.preferences.region)

        val today = AppJson.decodeFromString<Today>(
            """{"state":"not_started","context":{"labels":["저녁","비"],"weather":{"region":"seoul","region_name":"서울","temperature":11.5,"code":61,"keys":["weather:rain"]}},
               "context_words":[{"id":7,"word":"umbrella","meaning_ko":"우산","reason":"비"}]}""",
        )
        assertEquals("umbrella", today.contextWords[0].word)
        assertEquals("서울", today.context!!.weather!!.regionName)
    }
}
