<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * 회의 11-24 §1 — 예전에 암호화 없이 저장한 GPT·제미나이 연결 키('mcp_key' 행)를
 * 암호화해서 'server.mcp_key' 행으로 옮긴다. 키 값은 그대로라 이미 연결한 GPT·제미나이 주소는 계속 쓸 수 있다.
 */
return new class extends Migration
{
    public function up(): void
    {
        $row = DB::table('settings')->where('key', 'mcp_key')->first();
        if (! $row) {
            return;
        }
        $key = json_decode((string) $row->value, true);
        if (is_string($key) && $key !== '' && ! DB::table('settings')->where('key', 'server.mcp_key')->exists()) {
            DB::table('settings')->insert([
                'key' => 'server.mcp_key',
                'value' => json_encode(Crypt::encryptString($key)),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        DB::table('settings')->where('key', 'mcp_key')->delete();
    }

    public function down(): void
    {
        $row = DB::table('settings')->where('key', 'server.mcp_key')->first();
        if ($row) {
            DB::table('settings')->updateOrInsert(['key' => 'mcp_key'], [
                'value' => json_encode(Crypt::decryptString((string) json_decode((string) $row->value, true))),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('settings')->where('key', 'server.mcp_key')->delete();
        }
    }
};
