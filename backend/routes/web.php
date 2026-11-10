<?php

use Illuminate\Support\Facades\Route;

// 화면은 frontend/(Next.js)가 맡는다. 일반 호스팅으로 갈 경우 정적 빌드한 관리자 화면이
// public/admin/ 에 들어가 웹서버가 바로 내준다(frontend/README 참고).
Route::get('/', fn () => response()->json(['name' => 'studycard', 'status' => 'ok']));
