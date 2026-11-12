<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Course;
use App\Models\StudySet;
use App\Models\Word;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * 샘플 영단어 70개 — 개발·시연용. 예문과 정의는 직접 지은 문장(다른 앱·사전 문장 복사 안 함, CLAUDE.md 저작권 원칙).
 * 과정 2개(4세트 + 3세트) × 10단어, 상황별 노출 꼬리표 포함. 모두 태그 "샘플"이 붙어 있어 관리자 단어 검색에서 "샘플"로 찾아 지울 수 있다.
 * 발음 음성·그림 파일은 없다(관리자 화면에서 올림).
 *
 *   php artisan db:seed --class=SampleWordsSeeder   (여러 번 돌려도 같은 결과)
 */
class SampleWordsSeeder extends Seeder
{
    /** [단어, 품사, 한국어 뜻, 영영 정의, 영문 예문, 예문 해석, CEFR, 발음기호, 유의어] */
    private const COURSES = [
        ['title' => '왕초보 생활영어', 'level' => 'A1', 'description' => '인사부터 음식, 집안일까지 매일 쓰는 쉬운 단어', 'sets' => [
            ['title' => '1주차 · 기본 인사', 'category' => '인사', 'words' => [
                ['hello', 'interjection', '안녕하세요', 'a word you say when you meet someone', 'I say hello to my neighbor every morning.', '나는 매일 아침 이웃에게 인사한다.', 'A1', '/həˈloʊ/', ['hi']],
                ['thank', 'verb', '감사하다', 'to tell someone you are happy about what they did', 'I want to thank you for your help.', '도와주셔서 감사드리고 싶어요.', 'A1', '/θæŋk/', []],
                ['welcome', 'adjective', '환영받는', 'happy to have someone visit you', 'You are always welcome in our home.', '당신은 언제든 우리 집에 환영이에요.', 'A1', '/ˈwel.kəm/', []],
                ['sorry', 'adjective', '미안한', 'feeling bad about something you did', 'I am sorry I was late.', '늦어서 미안해요.', 'A1', '/ˈsɑːr.i/', []],
                ['please', 'adverb', '부디, 제발 (부탁할 때)', 'a polite word you use when you ask for something', 'Can I have some water, please?', '물 좀 주시겠어요?', 'A1', '/pliːz/', []],
                ['goodbye', 'interjection', '안녕히 가세요', 'a word you say when someone leaves', 'We said goodbye at the bus stop.', '우리는 버스 정류장에서 작별 인사를 했다.', 'A1', '/ˌɡʊdˈbaɪ/', ['bye']],
                ['morning', 'noun', '아침, 오전', 'the early part of the day', 'I drink tea every morning.', '나는 매일 아침 차를 마신다.', 'A1', '/ˈmɔːr.nɪŋ/', []],
                ['name', 'noun', '이름', 'the word people call you', 'My name is Minsu.', '제 이름은 민수입니다.', 'A1', '/neɪm/', []],
                ['friend', 'noun', '친구', 'a person you like and know well', 'My old friend called me today.', '오랜 친구가 오늘 전화했다.', 'A1', '/frend/', ['buddy']],
                ['nice', 'adjective', '좋은, 친절한', 'pleasant or kind', 'It is nice to meet you.', '만나서 반가워요.', 'A1', '/naɪs/', ['kind']],
            ]],
            ['title' => '2주차 · 음식', 'category' => '음식', 'words' => [
                ['water', 'noun', '물', 'the clear liquid you drink', 'Please drink enough water in summer.', '여름에는 물을 충분히 마시세요.', 'A1', '/ˈwɑː.t̬ɚ/', []],
                ['rice', 'noun', '쌀, 밥', 'small white grains that people cook and eat', 'We eat rice with soup.', '우리는 밥을 국과 함께 먹는다.', 'A1', '/raɪs/', []],
                ['bread', 'noun', '빵', 'a food made from flour and baked', 'She buys fresh bread on Sunday.', '그녀는 일요일에 갓 구운 빵을 산다.', 'A1', '/bred/', []],
                ['coffee', 'noun', '커피', 'a hot brown drink', 'Let us have coffee after lunch.', '점심 먹고 커피 마셔요.', 'A1', '/ˈkɑː.fi/', []],
                ['apple', 'noun', '사과', 'a round fruit that is red or green', 'An apple a day keeps me full until lunch.', '사과 하나면 점심까지 든든하다.', 'A1', '/ˈæp.əl/', []],
                ['delicious', 'adjective', '맛있는', 'tasting very good', 'Your kimchi soup is delicious.', '당신이 끓인 김치찌개가 맛있어요.', 'A2', '/dɪˈlɪʃ.əs/', ['tasty']],
                ['hungry', 'adjective', '배고픈', 'wanting to eat', 'I am hungry, so let us eat now.', '배고프니 지금 먹어요.', 'A1', '/ˈhʌŋ.ɡri/', []],
                ['breakfast', 'noun', '아침 식사', 'the first meal of the day', 'I have eggs for breakfast.', '나는 아침으로 달걀을 먹는다.', 'A1', '/ˈbrek.fəst/', []],
                ['cook', 'verb', '요리하다', 'to make food hot and ready to eat', 'My husband likes to cook on weekends.', '남편은 주말에 요리하는 것을 좋아한다.', 'A1', '/kʊk/', []],
                ['sweet', 'adjective', '달콤한', 'tasting like sugar', 'This melon is very sweet.', '이 멜론은 아주 달다.', 'A1', '/swiːt/', []],
            ]],
            ['title' => '3주차 · 날씨와 명절', 'category' => '생활', 'words' => [
                ['umbrella', 'noun', '우산', 'a thing you hold over your head when it rains', 'Take an umbrella because it may rain.', '비가 올지 모르니 우산을 챙기세요.', 'A1', '/ʌmˈbrel.ə/', []],
                ['rain', 'noun', '비', 'water that falls from the clouds', 'The rain stopped in the afternoon.', '오후에 비가 그쳤다.', 'A1', '/reɪn/', []],
                ['snow', 'noun', '눈', 'soft white pieces of frozen water that fall from the sky', 'The children played in the snow.', '아이들이 눈 속에서 놀았다.', 'A1', '/snoʊ/', []],
                ['cold', 'adjective', '추운', 'having a low temperature', 'It is cold, so wear a warm coat.', '추우니 따뜻한 외투를 입으세요.', 'A1', '/koʊld/', ['chilly']],
                ['hot', 'adjective', '더운, 뜨거운', 'having a high temperature', 'It is too hot to walk outside now.', '지금은 밖을 걷기엔 너무 덥다.', 'A1', '/hɑːt/', []],
                ['sunny', 'adjective', '화창한', 'with a lot of light from the sun', 'It is a sunny day for a picnic.', '소풍 가기 좋은 화창한 날이다.', 'A1', '/ˈsʌn.i/', []],
                ['holiday', 'noun', '휴일, 명절', 'a day when people do not go to work', 'The whole family meets on the holiday.', '명절에는 온 가족이 모인다.', 'A1', '/ˈhɑː.lə.deɪ/', ['vacation']],
                ['gift', 'noun', '선물', 'something you give to someone', 'I bought a gift for my grandson.', '손자에게 줄 선물을 샀다.', 'A1', '/ɡɪft/', ['present']],
                ['moon', 'noun', '달', 'the round thing that shines in the sky at night', 'The moon is very bright tonight.', '오늘 밤 달이 아주 밝다.', 'A1', '/muːn/', []],
                ['bow', 'verb', '절하다, 고개 숙여 인사하다', 'to bend your body forward to show respect', 'We bow to our parents on New Year’s Day.', '우리는 설날에 부모님께 절을 한다.', 'A2', '/baʊ/', []],
            ]],
            ['title' => '4주차 · 집과 가족', 'category' => '생활', 'words' => [
                ['family', 'noun', '가족', 'parents, children, and other people related to you', 'My family eats dinner together.', '우리 가족은 저녁을 함께 먹는다.', 'A1', '/ˈfæm.əl.i/', []],
                ['house', 'noun', '집', 'a building where people live', 'Their house has a small garden.', '그들의 집에는 작은 정원이 있다.', 'A1', '/haʊs/', ['home']],
                ['room', 'noun', '방', 'a part of a house with walls and a door', 'This room is warm and bright.', '이 방은 따뜻하고 밝다.', 'A1', '/ruːm/', []],
                ['door', 'noun', '문', 'the thing you open to go in or out', 'Please close the door.', '문 좀 닫아 주세요.', 'A1', '/dɔːr/', []],
                ['window', 'noun', '창문', 'an opening in a wall with glass', 'I open the window to get fresh air.', '신선한 공기를 마시려고 창문을 연다.', 'A1', '/ˈwɪn.doʊ/', []],
                ['sleep', 'verb', '자다', 'to rest with your eyes closed at night', 'I sleep for seven hours every night.', '나는 매일 밤 일곱 시간 잔다.', 'A1', '/sliːp/', []],
                ['wash', 'verb', '씻다, 빨다', 'to clean something with water', 'Wash your hands before you eat.', '먹기 전에 손을 씻으세요.', 'A1', '/wɑːʃ/', []],
                ['clean', 'verb', '청소하다', 'to make something free from dirt', 'We clean the house on Saturday.', '우리는 토요일에 집을 청소한다.', 'A1', '/kliːn/', []],
                ['today', 'adverb', '오늘', 'on this day', 'It is sunny today.', '오늘은 날씨가 맑다.', 'A1', '/təˈdeɪ/', []],
                ['tomorrow', 'adverb', '내일', 'on the day after today', 'I will visit my mother tomorrow.', '내일 어머니를 뵈러 갈 것이다.', 'A1', '/təˈmɑːr.oʊ/', []],
            ]],
        ]],
        ['title' => '초급 여행영어', 'level' => 'A2', 'description' => '공항, 쇼핑, 병원에서 바로 쓰는 단어', 'sets' => [
            ['title' => '1주차 · 공항과 이동', 'category' => '여행', 'words' => [
                ['airport', 'noun', '공항', 'a place where planes take off and land', 'We got to the airport two hours early.', '우리는 공항에 두 시간 일찍 도착했다.', 'A1', '/ˈer.pɔːrt/', []],
                ['ticket', 'noun', '표, 티켓', 'a paper or card that lets you travel or enter', 'Show your ticket at the gate.', '탑승구에서 표를 보여 주세요.', 'A1', '/ˈtɪk.ɪt/', []],
                ['passport', 'noun', '여권', 'a small book that lets you travel to other countries', 'Keep your passport in a safe place.', '여권은 안전한 곳에 보관하세요.', 'A2', '/ˈpæs.pɔːrt/', []],
                ['luggage', 'noun', '짐, 수하물', 'the bags you take on a trip', 'My luggage is too heavy.', '내 짐이 너무 무겁다.', 'A2', '/ˈlʌɡ.ɪdʒ/', ['baggage']],
                ['seat', 'noun', '좌석', 'a place where you sit', 'Is this seat free?', '이 자리 비어 있나요?', 'A1', '/siːt/', []],
                ['arrive', 'verb', '도착하다', 'to reach a place', 'The train will arrive at noon.', '기차는 정오에 도착할 것이다.', 'A2', '/əˈraɪv/', ['reach']],
                ['leave', 'verb', '떠나다, 출발하다', 'to go away from a place', 'The bus will leave in ten minutes.', '버스는 10분 뒤에 출발한다.', 'A1', '/liːv/', ['depart']],
                ['map', 'noun', '지도', 'a picture that shows where places are', 'I looked at the map to find the hotel.', '호텔을 찾으려고 지도를 봤다.', 'A1', '/mæp/', []],
                ['station', 'noun', '역, 정거장', 'a place where trains or buses stop', 'Where is the nearest subway station?', '가장 가까운 지하철역이 어디예요?', 'A1', '/ˈsteɪ.ʃən/', []],
                ['late', 'adjective', '늦은', 'coming after the usual or planned time', 'The flight is one hour late.', '비행기가 한 시간 늦는다.', 'A1', '/leɪt/', []],
            ]],
            ['title' => '2주차 · 쇼핑', 'category' => '쇼핑', 'words' => [
                ['price', 'noun', '가격', 'the money you need to buy something', 'What is the price of this bag?', '이 가방 가격이 얼마예요?', 'A1', '/praɪs/', ['cost']],
                ['cheap', 'adjective', '싼', 'not costing much money', 'The fruit at this market is cheap.', '이 시장 과일은 싸다.', 'A1', '/tʃiːp/', []],
                ['expensive', 'adjective', '비싼', 'costing a lot of money', 'This watch is too expensive for me.', '이 시계는 나한테 너무 비싸다.', 'A1', '/ɪkˈspen.sɪv/', []],
                ['buy', 'verb', '사다', 'to get something by paying money', 'I want to buy a warm jacket.', '따뜻한 재킷을 사고 싶어요.', 'A1', '/baɪ/', ['purchase']],
                ['pay', 'verb', '지불하다', 'to give money for something', 'Can I pay by card?', '카드로 계산해도 되나요?', 'A1', '/peɪ/', []],
                ['size', 'noun', '크기, 치수', 'how big or small something is', 'Do you have this shirt in a larger size?', '이 셔츠 더 큰 치수 있나요?', 'A1', '/saɪz/', []],
                ['change', 'noun', '거스름돈', 'money you get back when you pay too much', 'Here is your change.', '여기 거스름돈입니다.', 'A2', '/tʃeɪndʒ/', []],
                ['receipt', 'noun', '영수증', 'a paper that shows what you paid', 'Please keep the receipt.', '영수증은 보관해 주세요.', 'A2', '/rɪˈsiːt/', []],
                ['discount', 'noun', '할인', 'a lower price than usual', 'Seniors get a discount on Tuesdays.', '화요일에는 어르신 할인이 있다.', 'A2', '/ˈdɪs.kaʊnt/', []],
                ['try', 'verb', '(옷을) 입어 보다, 시도하다', 'to put on clothes to see if they fit; to do something to see if it works', 'Can I try this coat on?', '이 코트 입어 봐도 될까요?', 'A1', '/traɪ/', []],
            ]],
            ['title' => '3주차 · 건강', 'category' => '건강', 'words' => [
                ['doctor', 'noun', '의사', 'a person whose job is to help sick people', 'You should see a doctor.', '의사에게 진찰을 받아 보세요.', 'A1', '/ˈdɑːk.tɚ/', []],
                ['medicine', 'noun', '약', 'something you take to feel better when you are sick', 'Take this medicine after meals.', '이 약은 식후에 드세요.', 'A2', '/ˈmed.ɪ.sən/', []],
                ['pain', 'noun', '통증, 아픔', 'the feeling you have when part of your body hurts', 'I have a pain in my knee.', '무릎에 통증이 있어요.', 'A2', '/peɪn/', ['ache']],
                ['fever', 'noun', '열', 'a body temperature that is higher than normal', 'My grandson has a fever.', '손자가 열이 난다.', 'A2', '/ˈfiː.vɚ/', []],
                ['rest', 'verb', '쉬다', 'to stop working and relax', 'Rest at home for a few days.', '며칠 집에서 쉬세요.', 'A1', '/rest/', ['relax']],
                ['walk', 'verb', '걷다', 'to move on foot', 'I walk in the park after dinner.', '나는 저녁 먹고 공원을 걷는다.', 'A1', '/wɑːk/', []],
                ['healthy', 'adjective', '건강한', 'well and not sick', 'Vegetables help you stay healthy.', '채소는 건강을 지키는 데 도움이 된다.', 'A1', '/ˈhel.θi/', ['well']],
                ['hospital', 'noun', '병원', 'a building where sick people get care', 'The hospital is next to the bank.', '병원은 은행 옆에 있다.', 'A1', '/ˈhɑː.spɪ.t̬əl/', []],
                ['careful', 'adjective', '조심하는', 'thinking about what you do so you do not get hurt', 'Be careful on the icy road.', '빙판길 조심하세요.', 'A2', '/ˈker.fəl/', []],
                ['exercise', 'verb', '운동하다', 'to move your body to stay strong', 'I exercise for thirty minutes a day.', '나는 하루에 30분 운동한다.', 'A1', '/ˈek.sɚ.saɪz/', []],
            ]],
        ]],
    ];

    /** 상황별 노출 꼬리표(App\Services\Context\Contexts) — 시간대·날씨·계절·휴일에 더 자주 나온다 */
    private const CONTEXTS = [
        'hello' => ['time:morning'], 'morning' => ['time:morning'], 'breakfast' => ['time:morning'], 'coffee' => ['time:morning', 'time:afternoon'],
        'exercise' => ['time:morning'], 'hungry' => ['time:afternoon'], 'cook' => ['time:evening', 'holiday:seollal', 'holiday:chuseok'],
        'sleep' => ['time:night'], 'tomorrow' => ['time:night'], 'goodbye' => ['time:evening'], 'moon' => ['time:night', 'holiday:chuseok'],
        'umbrella' => ['weather:rain'], 'rain' => ['weather:rain', 'season:summer'], 'snow' => ['weather:snow', 'season:winter', 'holiday:christmas'],
        'cold' => ['weather:cold', 'season:winter'], 'fever' => ['weather:cold', 'season:winter'], 'medicine' => ['weather:cold'],
        'hot' => ['weather:hot', 'season:summer'], 'water' => ['weather:hot', 'season:summer'], 'sweet' => ['season:summer'],
        'sunny' => ['weather:clear', 'season:spring'], 'walk' => ['weather:clear', 'season:spring', 'season:autumn'], 'window' => ['weather:clear', 'season:spring'],
        'holiday' => ['day:holiday', 'holiday:seollal', 'holiday:chuseok'], 'rest' => ['day:weekend', 'day:holiday'], 'clean' => ['day:weekend'],
        'family' => ['holiday:seollal', 'holiday:chuseok', 'holiday:parents'], 'bow' => ['holiday:seollal'], 'thank' => ['holiday:parents'],
        'gift' => ['holiday:christmas', 'holiday:children', 'holiday:parents', 'holiday:seollal'], 'welcome' => ['holiday:chuseok'],
        'airport' => ['day:holiday'], 'ticket' => ['day:holiday'], 'luggage' => ['day:holiday'], 'discount' => ['day:weekend'],
    ];

    public function run(): void
    {
        DB::transaction(function () {
            foreach (['인사', '음식', '생활', '여행', '쇼핑', '건강'] as $i => $name) {
                Category::firstOrCreate(['name' => $name], ['sort_order' => $i + 1]);
            }
            foreach (self::COURSES as $ci => $c) {
                $course = Course::updateOrCreate(['title' => $c['title']], ['level' => $c['level'], 'description' => $c['description'], 'status' => 'published', 'sort_order' => $ci + 1]);
                foreach ($c['sets'] as $si => $s) {
                    $category = Category::where('name', $s['category'])->first();
                    $set = StudySet::updateOrCreate(['course_id' => $course->id, 'title' => $s['title']],
                        ['level' => $c['level'], 'category_id' => $category->id, 'sequence' => $si + 1, 'status' => 'published', 'description' => null]);
                    $sync = [];
                    foreach ($s['words'] as $wi => [$word, $pos, $ko, $def, $ex, $exKo, $level, $ipa, $syn]) {
                        $w = Word::updateOrCreate(['word' => $word, 'part_of_speech' => $pos], [
                            'meaning_ko' => $ko, 'definition_en' => $def, 'example_en' => $ex, 'example_ko' => $exKo,
                            'level' => $level, 'category_id' => $category->id, 'pronunciation_text' => $ipa,
                            'synonyms' => $syn ?: null, 'tags' => ['샘플'], 'contexts' => self::CONTEXTS[$word] ?? null, 'status' => 'published', 'source' => 'manual',
                            'published_at' => now(),
                        ]);
                        $sync[$w->id] = ['sequence' => $wi + 1];
                    }
                    $set->words()->sync($sync);
                }
            }
        });
    }
}
