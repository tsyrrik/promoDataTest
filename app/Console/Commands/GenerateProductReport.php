<?php

namespace App\Console\Commands;

use App\Enums\ProcessStatusId;
use App\Models\ReportProcess;
use App\Services\ProductReportService;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class GenerateProductReport extends Command
{
    protected $signature = 'report:generate {category_id}';

    protected $description = 'Сформировать CSV-отчет по товарам категории';

    public function handle(ProductReportService $reportService): int
    {
        $categoryId = filter_var(
            $this->argument('category_id'),
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]],
        );

        if ($categoryId === false) {
            $this->error('category_id должен быть положительным целым числом.');

            return self::INVALID;
        }

        $pid = getmypid() ?: 0;
        $commandStartedAt = now();
        $processStartedAt = hrtime(true);
        $activeProcess = null;
        $generatedPath = null;

        try {
            $activeProcess = $this->startProcess($pid, $commandStartedAt);
            $manufacturerIds = $reportService->manufacturerIds($categoryId);

            if ($manufacturerIds->isEmpty()) {
                $this->finishProcess(
                    $activeProcess,
                    ProcessStatusId::Failed,
                    $processStartedAt,
                );
                $this->error("В категории {$categoryId} нет товаров.");

                return self::FAILURE;
            }

            foreach ($manufacturerIds as $index => $manufacturerId) {
                if ($index > 0) {
                    $activeProcess = null;
                    $processStartedAt = hrtime(true);
                    $activeProcess = $this->startProcess($pid, $commandStartedAt);
                }

                $generatedPath = $reportService->generate(
                    $categoryId,
                    $manufacturerId,
                    $commandStartedAt,
                );

                $this->finishProcess(
                    $activeProcess,
                    ProcessStatusId::Completed,
                    $processStartedAt,
                    $generatedPath,
                );

                $completedPath = $generatedPath;
                $activeProcess = null;
                $generatedPath = null;
                $this->info("Отчет сформирован: {$completedPath}");
            }

            return self::SUCCESS;
        } catch (Throwable $exception) {
            if ($activeProcess instanceof ReportProcess) {
                $this->markAsFailed($activeProcess, $processStartedAt);
            }

            if ($generatedPath !== null) {
                try {
                    $reportService->delete($generatedPath);
                } catch (Throwable $cleanupException) {
                    Log::error('Не удалось удалить несогласованный CSV-отчет.', [
                        'category_id' => $categoryId,
                        'rp_pid' => $pid,
                        'path' => $generatedPath,
                        'exception' => $cleanupException,
                    ]);
                }
            }

            Log::error('Ошибка формирования отчета.', [
                'category_id' => $categoryId,
                'rp_pid' => $pid,
                'exception' => $exception,
            ]);

            $this->error('Не удалось сформировать отчет. Подробности записаны в журнал Laravel.');

            return self::FAILURE;
        }
    }

    private function startProcess(int $pid, CarbonInterface $startedAt): ReportProcess
    {
        return ReportProcess::create([
            'rp_pid' => $pid,
            'rp_start_datetime' => $startedAt,
            'ps_id' => ProcessStatusId::Started,
        ]);
    }

    private function finishProcess(
        ReportProcess $process,
        ProcessStatusId $status,
        int $startedAt,
        ?string $path = null,
    ): void {
        $process->update([
            'rp_exec_time' => $this->executionTime($startedAt),
            'ps_id' => $status,
            'rp_file_save_path' => $path,
        ]);
    }

    private function markAsFailed(ReportProcess $process, int $startedAt): void
    {
        try {
            $this->finishProcess($process, ProcessStatusId::Failed, $startedAt);
        } catch (Throwable) {
        }
    }

    private function executionTime(int $startedAt): float
    {
        return round((hrtime(true) - $startedAt) / 1_000_000_000, 3);
    }
}
