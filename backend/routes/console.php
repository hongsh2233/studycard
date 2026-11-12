<?php

use App\Models\Setting;
use App\Models\StudySet;
use App\Models\User;
use App\Models\WordImport;
use App\Services\Push\PushDispatcher;
use App\Services\WordImporter;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// 단어 CSV 가져오기(관리자 화면 "CSV 등록"과 같은 템플릿·검사) — 정상 행만 등록, 오류 행은 출력
Artisan::command('words:import {file} {--set= : 학습세트 ID — 넣으면 세트에도 추가} {--duplicate= : skip / update / error}', function (WordImporter $importer) {
    $set = $this->option('set') ? StudySet::find($this->option('set')) : null;
    if ($this->option('set') && ! $set) {
        $this->error('학습세트를 찾을 수 없습니다.');

        return 1;
    }
    $import = $importer->preview($this->argument('file'), basename($this->argument('file')), $this->option('duplicate') ?: Setting::read('csv_duplicate_policy'), $set, null);
    if ($import->status === 'failed') {
        $this->error($import->error);

        return 1;
    }
    $this->info("{$import->total_rows}행 중 정상 {$import->valid_rows} / 오류 {$import->invalid_rows}");
    foreach (array_slice(array_filter($import->rows, fn ($r) => $r['errors']), 0, 30) as $r) {
        $this->warn("{$r['line']}행: ".implode(', ', $r['errors']));
    }
    if ($import->valid_rows) {
        $import = $importer->commit($import);
        $this->info("새로 등록 {$import->created_count}개 · 갱신 {$import->updated_count}개 (검수대기)");
    }

    return 0;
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
        ['name' => $this->argument('name'), 'password' => $password, 'role' => 'superadmin', 'status' => 'active'],
    );
    $this->info("최고관리자 준비 완료: {$user->email}");

    return 0;
})->purpose('최고관리자 계정 만들기');

// 예약 푸시 발송(설계서 21.2) — 1분마다
Artisan::command('push:dispatch', function (PushDispatcher $dispatcher) {
    $n = $dispatcher->dispatchDue();
    if ($n) {
        $this->info("푸시 {$n}건 발송");
    }
})->purpose('예약 시간이 된 푸시 발송');

Schedule::command('push:dispatch')->everyMinute()->withoutOverlapping();

// 미리보기만 하고 버려둔 CSV 가져오기 정리(7일)
Schedule::call(fn () => WordImport::where('status', 'previewed')->where('created_at', '<', now()->subDays(7))->update(['status' => 'cancelled']))->daily();
