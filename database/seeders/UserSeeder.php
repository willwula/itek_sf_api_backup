<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // 管理員帳號
        \App\Models\User::firstOrCreate(
            ['email' => 'admin@smartfire.com'],
            [
                'name' => '系統管理員',
                'password' => \Illuminate\Support\Facades\Hash::make('admin123'),
                'role' => 'admin',
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );

        // 操作員帳號
        \App\Models\User::firstOrCreate(
            ['email' => 'operator@smartfire.com'],
            [
                'name' => '系統操作員',
                'password' => \Illuminate\Support\Facades\Hash::make('operator123'),
                'role' => 'operator',
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );

        // 監控員帳號
        \App\Models\User::firstOrCreate(
            ['email' => 'monitor@smartfire.com'],
            [
                'name' => '系統監控員',
                'password' => \Illuminate\Support\Facades\Hash::make('monitor123'),
                'role' => 'monitor',
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );

        // 測試帳號 (與前端預設值對應)
        \App\Models\User::firstOrCreate(
            ['email' => 'admin@example.com'],
            [
                'name' => '測試管理員',
                'password' => \Illuminate\Support\Facades\Hash::make('password'),
                'role' => 'admin',
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );

        $this->command->info('用戶 seeder 執行完成！');
        $this->command->info('管理員: admin@smartfire.com / admin123');
        $this->command->info('操作員: operator@smartfire.com / operator123');
        $this->command->info('監控員: monitor@smartfire.com / monitor123');
        $this->command->info('測試帳號: admin@example.com / password');
    }
}
