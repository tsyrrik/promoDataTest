<?php

namespace Tests\Feature;

use App\Enums\ProcessStatusId;
use App\Models\ReportProcess;
use App\Services\ProductReportService;
use Illuminate\Console\Command;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class GenerateProductReportCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-07-29 12:34:56');
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_it_generates_minimum_and_maximum_prices_for_last_seven_days(): void
    {
        $manufacturerId = $this->createManufacturer('Производитель');
        $firstProductId = $this->createProduct('Товар, первый', 10, $manufacturerId);
        $secondProductId = $this->createProduct('Второй товар', 10, $manufacturerId);

        $this->createPrice($firstProductId, '100.00', '2026-07-23');
        $this->createPrice($firstProductId, '90.456', '2026-07-27');
        $this->createPrice($firstProductId, '120.10', '2026-07-29');
        $this->createPrice($firstProductId, '1.00', '2026-07-22');
        $this->createPrice($secondProductId, '50', '2026-07-28');

        $path = "reports/report_{$manufacturerId}_10_2026-07-29_12-34-56.csv";

        $this->artisan('report:generate', ['category_id' => 10])
            ->expectsOutput("Отчет сформирован: {$path}")
            ->assertSuccessful();

        Storage::disk('local')->assertExists($path);

        $this->assertSame([
            ['manufacturer_name', 'product_name', 'price', 'price_date'],
            ['Производитель', 'Товар, первый', '90.46', '2026-07-27'],
            ['Производитель', 'Товар, первый', '120.10', '2026-07-29'],
            ['Производитель', 'Второй товар', '50.00', '2026-07-28'],
            ['Производитель', 'Второй товар', '50.00', '2026-07-28'],
        ], $this->csvRows(Storage::disk('local')->get($path)));

        $process = ReportProcess::query()->sole();

        $this->assertSame(ProcessStatusId::Completed, $process->ps_id);
        $this->assertSame($path, $process->rp_file_save_path);
        $this->assertNotNull($process->rp_exec_time);
    }

    public function test_product_without_prices_has_two_empty_rows(): void
    {
        $manufacturerId = $this->createManufacturer('Производитель');
        $this->createProduct('Без цены', 11, $manufacturerId);

        $path = "reports/report_{$manufacturerId}_11_2026-07-29_12-34-56.csv";

        $this->artisan('report:generate', ['category_id' => 11])
            ->assertSuccessful();

        $this->assertSame([
            ['manufacturer_name', 'product_name', 'price', 'price_date'],
            ['Производитель', 'Без цены', '', ''],
            ['Производитель', 'Без цены', '', ''],
        ], $this->csvRows(Storage::disk('local')->get($path)));
    }

    public function test_equal_prices_still_produce_minimum_and_maximum_rows(): void
    {
        $manufacturerId = $this->createManufacturer('Производитель');
        $productId = $this->createProduct('Одинаковая цена', 12, $manufacturerId);

        $this->createPrice($productId, '50', '2026-07-26');
        $this->createPrice($productId, '50', '2026-07-28');

        $path = "reports/report_{$manufacturerId}_12_2026-07-29_12-34-56.csv";

        $this->artisan('report:generate', ['category_id' => 12])
            ->assertSuccessful();

        $this->assertSame([
            ['manufacturer_name', 'product_name', 'price', 'price_date'],
            ['Производитель', 'Одинаковая цена', '50.00', '2026-07-28'],
            ['Производитель', 'Одинаковая цена', '50.00', '2026-07-28'],
        ], $this->csvRows(Storage::disk('local')->get($path)));
    }

    public function test_it_creates_a_report_for_each_manufacturer(): void
    {
        $firstManufacturerId = $this->createManufacturer('Первый');
        $secondManufacturerId = $this->createManufacturer('Второй');
        $firstProductId = $this->createProduct('Товар 1', 20, $firstManufacturerId);
        $secondProductId = $this->createProduct('Товар 2', 20, $secondManufacturerId);

        $this->createPrice($firstProductId, '10', '2026-07-29');
        $this->createPrice($secondProductId, '20', '2026-07-29');

        $this->artisan('report:generate', ['category_id' => 20])
            ->assertSuccessful();

        Storage::disk('local')->assertExists(
            "reports/report_{$firstManufacturerId}_20_2026-07-29_12-34-56.csv",
        );
        Storage::disk('local')->assertExists(
            "reports/report_{$secondManufacturerId}_20_2026-07-29_12-34-56.csv",
        );

        $this->assertSame(2, ReportProcess::query()->count());
        $this->assertSame(1, ReportProcess::query()->distinct()->count('rp_pid'));
    }

    public function test_missing_category_is_not_written_to_laravel_error_log(): void
    {
        Log::spy();

        $this->artisan('report:generate', ['category_id' => 404])
            ->expectsOutput('В категории 404 нет товаров.')
            ->assertFailed();

        $process = ReportProcess::query()->sole();

        $this->assertSame(ProcessStatusId::Failed, $process->ps_id);
        $this->assertNull($process->rp_file_save_path);
        $this->assertSame([], Storage::disk('local')->allFiles('reports'));
        Log::shouldNotHaveReceived('error');
    }

    public function test_invalid_category_argument_does_not_start_process(): void
    {
        Log::spy();

        $this->artisan('report:generate', ['category_id' => 'invalid'])
            ->expectsOutput('category_id должен быть положительным целым числом.')
            ->assertExitCode(Command::INVALID);

        $this->assertDatabaseCount('report_process', 0);
        Log::shouldNotHaveReceived('error');
    }

    public function test_two_runs_in_same_second_do_not_overwrite_report(): void
    {
        $manufacturerId = $this->createManufacturer('Производитель');
        $productId = $this->createProduct('Товар', 40, $manufacturerId);
        $this->createPrice($productId, '10', '2026-07-29');

        $path = "reports/report_{$manufacturerId}_40_2026-07-29_12-34-56.csv";

        $this->artisan('report:generate', ['category_id' => 40])
            ->assertSuccessful();

        $contents = Storage::disk('local')->get($path);
        Log::spy();

        $this->artisan('report:generate', ['category_id' => 40])
            ->expectsOutput(
                'Не удалось сформировать отчет. Подробности записаны в журнал Laravel.',
            )
            ->assertFailed();

        $this->assertSame($contents, Storage::disk('local')->get($path));
        $this->assertSame(
            [ProcessStatusId::Completed, ProcessStatusId::Failed],
            ReportProcess::query()->orderBy('rp_id')->get()->pluck('ps_id')->all(),
        );
        Log::shouldHaveReceived('error')->once();
    }

    public function test_real_filesystem_failure_is_logged(): void
    {
        $manufacturerId = $this->createManufacturer('Производитель');
        $productId = $this->createProduct('Товар', 50, $manufacturerId);
        $this->createPrice($productId, '10', '2026-07-29');

        $blockedRoot = storage_path('framework/testing/report-root-file');
        File::put($blockedRoot, 'not a directory');
        config(['filesystems.disks.local.root' => $blockedRoot]);
        Storage::forgetDisk('local');
        Log::spy();

        try {
            $this->artisan('report:generate', ['category_id' => 50])
                ->expectsOutput(
                    'Не удалось сформировать отчет. Подробности записаны в журнал Laravel.',
                )
                ->assertFailed();

            $this->assertSame(
                ProcessStatusId::Failed,
                ReportProcess::query()->sole()->ps_id,
            );
            Log::shouldHaveReceived('error')->once();
        } finally {
            Storage::forgetDisk('local');
            File::delete($blockedRoot);
        }
    }

    public function test_second_process_start_failure_does_not_change_completed_process(): void
    {
        $firstManufacturerId = $this->createManufacturer('Первый');
        $secondManufacturerId = $this->createManufacturer('Второй');
        $firstProductId = $this->createProduct('Товар 1', 60, $firstManufacturerId);
        $secondProductId = $this->createProduct('Товар 2', 60, $secondManufacturerId);
        $this->createPrice($firstProductId, '10', '2026-07-29');
        $this->createPrice($secondProductId, '20', '2026-07-29');

        $insertAttempts = 0;
        ReportProcess::creating(
            static function () use (&$insertAttempts): void {
                if (++$insertAttempts === 2) {
                    throw new RuntimeException('Second process insert failed');
                }
            },
        );
        Log::spy();

        try {
            $this->artisan('report:generate', ['category_id' => 60])
                ->assertFailed();

            $process = ReportProcess::query()->sole();
            $this->assertSame(ProcessStatusId::Completed, $process->ps_id);
            Storage::disk('local')->assertExists(
                "reports/report_{$firstManufacturerId}_60_2026-07-29_12-34-56.csv",
            );
            Storage::disk('local')->assertMissing(
                "reports/report_{$secondManufacturerId}_60_2026-07-29_12-34-56.csv",
            );
            Log::shouldHaveReceived('error')->once();
        } finally {
            ReportProcess::flushEventListeners();
        }
    }

    public function test_report_is_deleted_when_process_cannot_be_completed(): void
    {
        $manufacturerId = $this->createManufacturer('Производитель');
        $productId = $this->createProduct('Товар', 70, $manufacturerId);
        $this->createPrice($productId, '10', '2026-07-29');

        ReportProcess::updating(
            static function (ReportProcess $process): void {
                if ($process->ps_id === ProcessStatusId::Completed) {
                    throw new RuntimeException('Process completion failed');
                }
            },
        );
        Log::spy();

        try {
            $this->artisan('report:generate', ['category_id' => 70])
                ->assertFailed();

            $path = "reports/report_{$manufacturerId}_70_2026-07-29_12-34-56.csv";
            Storage::disk('local')->assertMissing($path);
            $this->assertSame(
                ProcessStatusId::Failed,
                ReportProcess::query()->sole()->ps_id,
            );
            Log::shouldHaveReceived('error')->once();
        } finally {
            ReportProcess::flushEventListeners();
        }
    }

    public function test_cleanup_failure_is_logged_separately(): void
    {
        $path = 'reports/report_1_80_2026-07-29_12-34-56.csv';
        $service = Mockery::mock(ProductReportService::class);
        $service->shouldReceive('manufacturerIds')->once()->with(80)->andReturn(collect([1]));
        $service->shouldReceive('generate')->once()->andReturn($path);
        $service->shouldReceive('delete')
            ->once()
            ->with($path)
            ->andThrow(new RuntimeException('Delete failed'));
        $this->app->instance(ProductReportService::class, $service);

        ReportProcess::updating(
            static function (ReportProcess $process): void {
                if ($process->ps_id === ProcessStatusId::Completed) {
                    throw new RuntimeException('Process completion failed');
                }
            },
        );
        Log::spy();

        try {
            $this->artisan('report:generate', ['category_id' => 80])
                ->assertFailed();

            $this->assertSame(
                ProcessStatusId::Failed,
                ReportProcess::query()->sole()->ps_id,
            );
            Log::shouldHaveReceived('error')->twice();
        } finally {
            ReportProcess::flushEventListeners();
        }
    }

    public function test_fatal_error_updates_process_and_is_written_to_log(): void
    {
        $service = Mockery::mock(ProductReportService::class);
        $service->shouldReceive('manufacturerIds')->once()->with(30)->andReturn(collect([1]));
        $service->shouldReceive('generate')->once()->andThrow(new RuntimeException('Disk failure'));
        $this->app->instance(ProductReportService::class, $service);

        Log::spy();

        $this->artisan('report:generate', ['category_id' => 30])
            ->expectsOutput(
                'Не удалось сформировать отчет. Подробности записаны в журнал Laravel.',
            )
            ->assertFailed();

        $this->assertSame(
            ProcessStatusId::Failed,
            ReportProcess::query()->sole()->ps_id,
        );
        Log::shouldHaveReceived('error')->once();
    }

    private function createManufacturer(string $name): int
    {
        return (int) DB::table('manufacturer')->insertGetId(
            ['manufacturer_name' => $name],
            'manufacturer_id',
        );
    }

    private function createProduct(
        string $name,
        int $categoryId,
        int $manufacturerId,
    ): int {
        return (int) DB::table('product')->insertGetId([
            'product_name' => $name,
            'category_id' => $categoryId,
            'manufacturer_id' => $manufacturerId,
        ], 'product_id');
    }

    private function createPrice(int $productId, string $price, string $date): void
    {
        DB::table('price')->insert([
            'product_id' => $productId,
            'price' => $price,
            'price_date' => $date,
        ]);
    }

    /**
     * @return list<list<string>>
     */
    private function csvRows(string $contents): array
    {
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, $contents);
        rewind($stream);

        $rows = [];

        while (($row = fgetcsv($stream, escape: '')) !== false) {
            $rows[] = $row;
        }

        fclose($stream);

        return $rows;
    }
}
