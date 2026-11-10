<?php

use App\Models\Deck;
use App\Models\User;
use App\Support\TermImporter;
use Illuminate\Support\Facades\Artisan;

// 단어 CSV 가져오기(관리자 화면 "CSV 가져오기"와 같은 형식)
Artisan::command('terms:import {file} {--deck= : 단어장 ID — 넣으면 단어장에도 추가}', function (TermImporter $importer) {
    $deck = $this->option('deck') ? Deck::find($this->option('deck')) : null;
    if ($this->option('deck') && ! $deck) {
        $this->error('단어장을 찾을 수 없습니다.');

        return 1;
    }
    $r = $importer->import($this->argument('file'), $deck);
    $this->info("새로 추가 {$r['created']}개 · 갱신 {$r['updated']}개 · 건너뜀 {$r['skipped']}개");
    foreach (array_slice($r['errors'], 0, 20) as $e) {
        $this->warn($e);
    }

    return $r['errors'] && ! $r['created'] && ! $r['updated'] ? 1 : 0;
})->purpose('단어 CSV 가져오기');

// 첫 최고관리자 만들기(서버에서 1회)
Artisan::command('admin:create {email} {name}', function () {
    $password = $this->secret('비밀번호(8자 이상)');
    if (strlen((string) $password) < 8) {
        $this->error('비밀번호는 8자 이상이어야 합니다.');

        return 1;
    }
    $user = User::updateOrCreate(
        ['email' => $this->argument('email')],
        ['name' => $this->argument('name'), 'password' => $password, 'role' => 'superadmin'],
    );
    $this->info("최고관리자 준비 완료: {$user->email}");

    return 0;
})->purpose('최고관리자 계정 만들기');
