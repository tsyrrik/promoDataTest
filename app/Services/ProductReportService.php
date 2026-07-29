<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\LazyCollection;
use RuntimeException;
use Throwable;

class ProductReportService
{
    public function __construct(
        private readonly FilesystemManager $filesystem,
    ) {}

    /**
     * @return Collection<int, int>
     */
    public function manufacturerIds(int $categoryId): Collection
    {
        return DB::table('product')
            ->where('category_id', $categoryId)
            ->distinct()
            ->orderBy('manufacturer_id')
            ->pluck('manufacturer_id')
            ->map(static fn (mixed $id): int => (int) $id);
    }

    public function generate(
        int $categoryId,
        int $manufacturerId,
        CarbonInterface $startedAt,
    ): string {
        $path = sprintf(
            'reports/report_%d_%d_%s.csv',
            $manufacturerId,
            $categoryId,
            $startedAt->format('Y-m-d_H-i-s'),
        );

        $disk = $this->disk();

        if (! $disk->exists('reports') && ! $disk->makeDirectory('reports')) {
            throw new RuntimeException('Не удалось создать каталог для CSV-отчетов.');
        }

        $stream = @fopen($disk->path($path), 'xb');

        if ($stream === false) {
            throw new RuntimeException(
                "CSV-файл уже существует или недоступен для записи: {$path}",
            );
        }

        try {
            $this->writeRow($stream, [
                'manufacturer_name',
                'product_name',
                'price',
                'price_date',
            ]);

            foreach ($this->reportRows($categoryId, $manufacturerId, $startedAt) as $row) {
                $this->writeRow($stream, [
                    $row->manufacturer_name,
                    $row->product_name,
                    $row->price !== null
                        ? number_format((float) $row->price, 2, '.', '')
                        : '',
                    $row->price_date ?? '',
                ]);
            }

            if (! fflush($stream)) {
                throw new RuntimeException("Не удалось сбросить CSV-файл на диск: {$path}");
            }

            if (! fclose($stream)) {
                throw new RuntimeException("Не удалось закрыть CSV-файл: {$path}");
            }
        } catch (Throwable $exception) {
            if (is_resource($stream)) {
                @fclose($stream);
            }

            try {
                $this->delete($path);
            } catch (Throwable $cleanupException) {
                Log::error('Не удалось удалить неполный CSV-отчет.', [
                    'path' => $path,
                    'exception' => $cleanupException,
                ]);
            }

            throw $exception;
        }

        return $path;
    }

    public function delete(string $path): void
    {
        if (! $this->disk()->delete($path)) {
            throw new RuntimeException("Не удалось удалить CSV-файл: {$path}");
        }
    }

    /**
     * @return LazyCollection<int, object{
     *     manufacturer_name: string,
     *     product_name: string,
     *     price: numeric-string|null,
     *     price_date: string|null
     * }>
     */
    private function reportRows(
        int $categoryId,
        int $manufacturerId,
        CarbonInterface $startedAt,
    ): LazyCollection {
        $startDate = $startedAt->copy()->subDays(6)->toDateString();
        $endDate = $startedAt->toDateString();

        $minimum = $this->extremePriceQuery(
            $categoryId,
            $manufacturerId,
            $startDate,
            $endDate,
            'ASC',
            'min',
        );

        $maximum = $this->extremePriceQuery(
            $categoryId,
            $manufacturerId,
            $startDate,
            $endDate,
            'DESC',
            'max',
        );

        return DB::query()
            ->fromSub($minimum->unionAll($maximum), 'report_rows')
            ->orderBy('product_id')
            ->orderByRaw("CASE price_type WHEN 'min' THEN 1 ELSE 2 END")
            ->cursor([
                'manufacturer_name',
                'product_name',
                'price',
                'price_date',
            ]);
    }

    private function extremePriceQuery(
        int $categoryId,
        int $manufacturerId,
        string $startDate,
        string $endDate,
        string $direction,
        string $type,
    ): Builder {
        $rankedPrices = DB::table('price as prices')
            ->join('product as products', 'products.product_id', '=', 'prices.product_id')
            ->where('products.category_id', $categoryId)
            ->where('products.manufacturer_id', $manufacturerId)
            ->whereBetween('prices.price_date', [$startDate, $endDate])
            ->select([
                'products.product_id',
                'prices.price',
                'prices.price_date',
            ])
            ->selectRaw(
                "ROW_NUMBER() OVER (
                    PARTITION BY products.product_id
                    ORDER BY prices.price {$direction}, prices.price_date DESC, prices.price_id DESC
                ) AS price_rank",
            );

        $alias = "ranked_{$type}";

        return DB::table('product as products')
            ->join(
                'manufacturer as manufacturers',
                'manufacturers.manufacturer_id',
                '=',
                'products.manufacturer_id',
            )
            ->leftJoinSub($rankedPrices, $alias, function ($join) use ($alias): void {
                $join->on("{$alias}.product_id", '=', 'products.product_id')
                    ->where("{$alias}.price_rank", 1);
            })
            ->where('products.category_id', $categoryId)
            ->where('products.manufacturer_id', $manufacturerId)
            ->select([
                'products.product_id',
                'manufacturer_name',
                'product_name',
                "{$alias}.price",
                "{$alias}.price_date",
            ])
            ->selectRaw('? AS price_type', [$type]);
    }

    /**
     * @param  resource  $stream
     * @param  list<string>  $fields
     */
    private function writeRow($stream, array $fields): void
    {
        if (fputcsv($stream, $fields, ',', '"', '') === false) {
            throw new RuntimeException('Не удалось записать строку CSV.');
        }
    }

    private function disk(): FilesystemAdapter
    {
        return $this->filesystem->disk('local');
    }
}
