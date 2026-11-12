package com.megaversity.wordcard.lock

import android.content.Context
import com.megaversity.wordcard.data.AppJson
import com.megaversity.wordcard.data.Card
import com.megaversity.wordcard.data.LockAnswer
import com.megaversity.wordcard.data.LockContext
import com.megaversity.wordcard.data.Preferences
import kotlinx.serialization.encodeToString
import java.time.LocalTime
import java.time.OffsetDateTime
import kotlin.random.Random

/**
 * 잠금화면 카드 묶음과 아직 못 보낸 알아요/몰라요를 기기에 둔다.
 * 화면을 켤 때 인터넷이 없어도 카드가 바로 떠야 하고(서버를 기다리지 않음), 응답은 나중에 한꺼번에 보낸다.
 *
 * 상황별 노출: 서버가 준 지금 상황(날씨·계절·주말/공휴일·다가오는 명절) + 기기 시각의 시간대에 맞는 카드를
 * context.ratio% 확률로 고른다. 같은 상황 카드는 최근 3번 안에 다시 안 나오게.
 */
class LockCardStore(context: Context) {
    private val prefs = context.getSharedPreferences("lock_cards", Context.MODE_PRIVATE)

    /** 사용자가 앱 설정에서 켰는지(기기 단위) */
    var enabled: Boolean
        get() = prefs.getBoolean("enabled", false)
        set(v) = prefs.edit().putBoolean("enabled", v).apply()

    var cards: List<Card>
        get() = prefs.getString("cards", null)?.let { runCatching { AppJson.decodeFromString<List<Card>>(it) }.getOrNull() } ?: emptyList()
        private set(v) = prefs.edit().putString("cards", AppJson.encodeToString(v)).apply()

    var preferences: Preferences
        get() = prefs.getString("prefs", null)?.let { runCatching { AppJson.decodeFromString<Preferences>(it) }.getOrNull() } ?: Preferences()
        private set(v) = prefs.edit().putString("prefs", AppJson.encodeToString(v)).apply()

    var situation: LockContext
        get() = prefs.getString("context", null)?.let { runCatching { AppJson.decodeFromString<LockContext>(it) }.getOrNull() } ?: LockContext()
        private set(v) = prefs.edit().putString("context", AppJson.encodeToString(v)).apply()

    val lastFetchedAt: Long get() = prefs.getLong("fetched_at", 0)

    fun replaceCards(cards: List<Card>, preferences: Preferences, context: LockContext = LockContext()) {
        this.cards = cards
        this.preferences = preferences
        this.situation = context
        prefs.edit().putInt("index", 0).putLong("fetched_at", System.currentTimeMillis()).apply()
    }

    /** 다음에 보여 줄 카드 — 상황 카드(확률) 또는 순서대로. 이미 답한 단어는 뒤로 미룬다. */
    @Synchronized
    fun nextCard(now: LocalTime = LocalTime.now(), random: Random = Random.Default): Card? {
        val list = cards
        if (list.isEmpty()) return null
        val answered = pending().map { it.wordId }.toSet()

        val ctx = situation
        if (ctx.ratio > 0 && random.nextInt(100) < ctx.ratio) {
            val active = ctx.keys.toSet() + timeKey(now)
            val recent = recentContextIds()
            val pick = list.filter { it.id !in answered && it.id !in recent && it.contexts.any { c -> c in active } }
                .maxByOrNull { c -> c.contexts.filter { it in active }.sumOf { weight(it) } * 10 + random.nextInt(10) }
            if (pick != null) {
                rememberContextShown(pick.id)
                return pick
            }
        }

        // 평소: 복습·새 단어 순서대로(시간대가 맞지 않는 시간대 전용 단어는 건너뜀)
        val start = prefs.getInt("index", 0)
        val order = list.indices.map { (start + it) % list.size }
        val nowKey = timeKey(now)
        val ok = { c: Card -> c.id !in answered && (c.contexts.none { it.startsWith("time:") } || nowKey in c.contexts || c.contexts.any { !it.startsWith("time:") }) }
        val pickIndex = order.firstOrNull { ok(list[it]) } ?: order.first()
        prefs.edit().putInt("index", (pickIndex + 1) % list.size).apply()
        return list[pickIndex]
    }

    @Synchronized
    fun addAnswer(wordId: Long, known: Boolean) {
        val list = pending() + LockAnswer(wordId, known, OffsetDateTime.now().toString())
        prefs.edit().putString("pending", AppJson.encodeToString(list.takeLast(500))).apply()
    }

    fun pending(): List<LockAnswer> =
        prefs.getString("pending", null)?.let { runCatching { AppJson.decodeFromString<List<LockAnswer>>(it) }.getOrNull() } ?: emptyList()

    /** 보낸 만큼만 지운다(보내는 사이 새로 쌓인 것은 남김) */
    @Synchronized
    fun removeSent(sent: List<LockAnswer>) {
        val left = pending().toMutableList()
        sent.forEach { left.remove(it) }
        prefs.edit().putString("pending", AppJson.encodeToString(left)).apply()
    }

    fun clear() {
        prefs.edit().clear().apply()
    }

    private fun recentContextIds(): List<Long> =
        prefs.getString("recent_ctx", "").orEmpty().split(",").mapNotNull { it.toLongOrNull() }

    private fun rememberContextShown(id: Long) {
        prefs.edit().putString("recent_ctx", (recentContextIds() + id).takeLast(3).joinToString(",")).apply()
    }

    companion object {
        /** 서버(App\Services\Context\ContextService::timeKey)와 같은 구간 */
        fun timeKey(t: LocalTime): String = when (t.hour) {
            in 5..10 -> "time:morning"
            in 11..16 -> "time:afternoon"
            in 17..20 -> "time:evening"
            else -> "time:night"
        }

        /** 명절·날씨처럼 드문 상황일수록 먼저 */
        fun weight(key: String): Int = when (key.substringBefore(':')) {
            "holiday" -> 5; "weather" -> 4; "day" -> 3; "season" -> 2; else -> 1
        }
    }
}
