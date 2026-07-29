<?php

namespace Tests\Feature;

use App\Enums\ProcessStatusId;
use App\Models\ReportProcess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReportProcessPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_page_displays_processes_download_link_and_failed_row(): void
    {
        $completed = ReportProcess::create([
            'rp_pid' => 111,
            'rp_start_datetime' => '2026-07-29 10:20:30',
            'rp_exec_time' => 1.234,
            'ps_id' => ProcessStatusId::Completed,
            'rp_file_save_path' => 'reports/report_1_10_2026-07-29_10-20-30.csv',
        ]);

        ReportProcess::create([
            'rp_pid' => 222,
            'rp_start_datetime' => '2026-07-29 11:20:30',
            'rp_exec_time' => 0.500,
            'ps_id' => ProcessStatusId::Failed,
        ]);

        $this->get('/')
            ->assertOk()
            ->assertSee('Контроль выполнения процессов')
            ->assertSee('Завершен')
            ->assertSee('Ошибка')
            ->assertSee('1.234 сек.')
            ->assertSee('report_1_10_2026-07-29_10-20-30.csv')
            ->assertSee(route('report-process.download', $completed))
            ->assertSee('class="failed"', false);
    }

    public function test_completed_report_can_be_downloaded(): void
    {
        $path = 'reports/report_1_10_2026-07-29_10-20-30.csv';
        Storage::disk('local')->put($path, "product_name,price\nТовар,10.00");

        $process = ReportProcess::create([
            'rp_pid' => 111,
            'rp_start_datetime' => '2026-07-29 10:20:30',
            'rp_exec_time' => 1,
            'ps_id' => ProcessStatusId::Completed,
            'rp_file_save_path' => $path,
        ]);

        $this->get(route('report-process.download', $process))
            ->assertOk()
            ->assertDownload(basename($path));
    }

    public function test_failed_report_cannot_be_downloaded(): void
    {
        $path = 'reports/failed.csv';
        Storage::disk('local')->put($path, 'data');

        $process = ReportProcess::create([
            'rp_pid' => 222,
            'rp_start_datetime' => '2026-07-29 10:20:30',
            'rp_exec_time' => 1,
            'ps_id' => ProcessStatusId::Failed,
            'rp_file_save_path' => $path,
        ]);

        $this->get(route('report-process.download', $process))
            ->assertNotFound();
    }

    public function test_process_log_is_paginated(): void
    {
        foreach (range(1, 51) as $index) {
            ReportProcess::create([
                'rp_pid' => $index,
                'rp_start_datetime' => "2026-07-29 10:20:{$index}",
                'rp_exec_time' => 1,
                'ps_id' => ProcessStatusId::Completed,
            ]);
        }

        $this->get('/')
            ->assertOk()
            ->assertSee('Страница 1 из 2')
            ->assertViewHas(
                'processes',
                static fn ($processes): bool => $processes->count() === 50
                    && $processes->total() === 51,
            );

        $this->get('/?page=2')
            ->assertOk()
            ->assertSee('Страница 2 из 2')
            ->assertViewHas(
                'processes',
                static fn ($processes): bool => $processes->count() === 1,
            );
    }
}
