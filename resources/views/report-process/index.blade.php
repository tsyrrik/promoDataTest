<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Контроль выполнения процессов</title>
    <style>
        body {
            margin: 0;
            color: #1f2937;
            background: #f3f4f6;
            font-family: Arial, sans-serif;
        }

        main {
            max-width: 1200px;
            margin: 40px auto;
            padding: 0 20px;
        }

        h1 {
            margin-bottom: 24px;
        }

        table {
            width: 100%;
            overflow: hidden;
            border-collapse: collapse;
            background: #fff;
            border-radius: 8px;
            box-shadow: 0 1px 3px rgb(0 0 0 / 10%);
        }

        th,
        td {
            padding: 12px 16px;
            border-bottom: 1px solid #e5e7eb;
            text-align: left;
        }

        th {
            background: #e5e7eb;
        }

        tr.failed {
            background: #fecaca;
        }

        a {
            color: #1d4ed8;
        }

        .empty {
            padding: 32px;
            color: #6b7280;
            text-align: center;
        }

        nav {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 16px;
            margin-top: 20px;
        }

        nav span {
            color: #6b7280;
        }
    </style>
</head>
<body>
<main>
    <h1>Контроль выполнения процессов</h1>

    <table>
        <thead>
        <tr>
            <th>Дата процесса</th>
            <th>Время запуска</th>
            <th>Время выполнения</th>
            <th>Идентификатор процесса</th>
            <th>Статус</th>
            <th>Файл</th>
        </tr>
        </thead>
        <tbody>
        @forelse ($processes as $process)
            <tr @class(['failed' => $process->isFailed()])>
                <td>{{ $process->rp_start_datetime->format('d.m.Y') }}</td>
                <td>{{ $process->rp_start_datetime->format('H:i:s') }}</td>
                <td>
                    {{ $process->rp_exec_time !== null
                        ? number_format((float) $process->rp_exec_time, 3, '.', '').' сек.'
                        : '—' }}
                </td>
                <td>{{ $process->rp_pid }}</td>
                <td>{{ $process->status->ps_name }}</td>
                <td>
                    @if ($process->isCompleted() && $process->rp_file_save_path !== null)
                        <a href="{{ route('report-process.download', $process) }}">
                            {{ basename($process->rp_file_save_path) }}
                        </a>
                    @else
                        —
                    @endif
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="6" class="empty">Процессы ещё не запускались.</td>
            </tr>
        @endforelse
        </tbody>
    </table>

    @if ($processes->hasPages())
        <nav aria-label="Навигация по журналу процессов">
            @if ($processes->onFirstPage())
                <span>Назад</span>
            @else
                <a href="{{ $processes->previousPageUrl() }}">Назад</a>
            @endif

            <span>Страница {{ $processes->currentPage() }} из {{ $processes->lastPage() }}</span>

            @if ($processes->hasMorePages())
                <a href="{{ $processes->nextPageUrl() }}">Вперёд</a>
            @else
                <span>Вперёд</span>
            @endif
        </nav>
    @endif
</main>
</body>
</html>
