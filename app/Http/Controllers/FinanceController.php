<?php

namespace App\Http\Controllers;

use App\Models\ClientLink;
use App\Support\Finance;
use App\Support\Stats;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Financeiro: faturamento total, por mês, por vídeo e as vendas. Valores só com o olhinho. */
class FinanceController extends Controller
{
    public function __invoke(Request $request): View
    {
        $visible = Finance::visible();
        $monthly = Stats::monthly(12);

        $sales = ClientLink::query()
            ->with('video:id,title')
            ->whereHas('video')
            ->whereNotNull('price_cents')
            ->where('price_cents', '>', 0)
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return view('finance.index', [
            'visible' => $visible,
            'overview' => Stats::overview(),
            'monthly' => [
                'labels' => $monthly['labels'],
                'revenue' => $visible ? $monthly['revenue'] : null,
                'sales' => $monthly['sales'],
            ],
            'byVideo' => Stats::byVideo(),
            'sales' => $sales,
        ]);
    }
}
