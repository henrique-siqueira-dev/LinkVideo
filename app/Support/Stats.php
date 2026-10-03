<?php

namespace App\Support;

use App\Models\ClientLink;
use App\Models\Video;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Números do painel (Início e Financeiro). Valores em centavos. */
class Stats
{
    public static function overview(): array
    {
        $monthStart = now()->startOfMonth();
        $sales = ClientLink::query()->whereNotNull('price_cents')->where('price_cents', '>', 0);

        $revenue = (int) (clone $sales)->sum('price_cents');
        $salesCount = (clone $sales)->count();

        return [
            'revenue_total' => $revenue,
            'revenue_month' => (int) (clone $sales)->where('created_at', '>=', $monthStart)->sum('price_cents'),
            'revenue_prev_month' => (int) (clone $sales)
                ->whereBetween('created_at', [$monthStart->copy()->subMonth(), $monthStart->copy()->subSecond()])
                ->sum('price_cents'),
            'sales_count' => $salesCount,
            'ticket' => $salesCount ? intdiv($revenue, $salesCount) : null,
            'links_total' => ClientLink::count(),
            'links_month' => ClientLink::where('created_at', '>=', $monthStart)->count(),
            'in_use' => ClientLink::whereNotNull('device_hash')->count(),
            'waiting' => ClientLink::whereNull('device_hash')->count(),
            'videos' => Video::count(),
        ];
    }

    /** Últimos N dias: rótulos "dd/mm", quantidade de links e faturamento por dia. */
    public static function daily(int $days = 30): array
    {
        $start = now()->subDays($days - 1)->startOfDay();
        $rows = ClientLink::where('created_at', '>=', $start)->get(['created_at', 'price_cents']);
        $byDay = $rows->groupBy(fn ($r) => $r->created_at->format('Y-m-d'));

        $labels = $links = $revenue = [];
        for ($day = $start->copy(); $day->lte(now()); $day->addDay()) {
            $items = $byDay->get($day->format('Y-m-d'), collect());
            $labels[] = $day->format('d/m');
            $links[] = $items->count();
            $revenue[] = (int) $items->sum('price_cents');
        }

        return compact('labels', 'links', 'revenue');
    }

    /** Últimos N meses: rótulos "out/26" e faturamento por mês. */
    public static function monthly(int $months = 12): array
    {
        $start = now()->startOfMonth()->subMonths($months - 1);
        $byMonth = ClientLink::where('created_at', '>=', $start)->get(['created_at', 'price_cents'])
            ->groupBy(fn ($r) => $r->created_at->format('Y-m'));

        $names = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
        $labels = $revenue = $sales = [];
        for ($month = $start->copy(); $month->lte(now()); $month->addMonth()) {
            $items = $byMonth->get($month->format('Y-m'), collect());
            $labels[] = $names[$month->month - 1].'/'.$month->format('y');
            $revenue[] = (int) $items->sum('price_cents');
            $sales[] = $items->where('price_cents', '>', 0)->count();
        }

        return compact('labels', 'revenue', 'sales');
    }

    /** Vídeos com mais clientes (e quanto cada um faturou). */
    public static function byVideo(?int $limit = null): Collection
    {
        return Video::query()
            ->withCount('clientLinks')
            ->withSum('clientLinks as revenue_cents', 'price_cents')
            ->orderByDesc('client_links_count')
            ->orderBy('title')
            ->when($limit, fn ($q) => $q->limit($limit))
            ->get(['id', 'title', 'price_cents', 'cover_path', 'updated_at']);
    }

    public static function monthName(Carbon $date): string
    {
        return ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'][$date->month - 1];
    }
}
