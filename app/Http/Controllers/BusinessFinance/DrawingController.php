<?php

namespace App\Http\Controllers\BusinessFinance;

use App\Http\Controllers\Controller;
use App\Models\BusinessFinance\OwnerDrawing;
use App\Models\BusinessFinance\OwnerRepayment;
use App\Services\BusinessFinance\BusinessVehicles;
use App\Services\BusinessFinance\DashboardService;
use App\Services\BusinessFinance\FreshStart;
use App\Services\BusinessFinance\GrowthPlanner;
use App\Services\BusinessFinance\Period;
use App\Services\BusinessFinance\ProfitLossService;
use App\Services\BusinessFinance\ReserveBalanceService;
use Illuminate\Http\Request;

class DrawingController extends Controller
{
    public function index(Request $request, ProfitLossService $profitLoss, ReserveBalanceService $reserves, BusinessVehicles $businessVehicles, DashboardService $dashboard)
    {
        if ($request->query('view') !== 'full') {
            $fresh = FreshStart::date();
            $sinceStart = $fresh ? Period::between($fresh->format('Y-m'), max($fresh, now()->toImmutable())->format('Y-m')) : new Period(now()->year);

            $month = new Period(now()->year, now()->month);
            $loans = OwnerDrawing::query()->with(['repayments', 'fund'])->where('to_repay', true)->orderBy('date')->get();

            // Withdrawals and money put back, newest first, in one list.
            $recent = OwnerDrawing::query()->with(['fund', 'repayments'])->latest('date')->latest('id')->limit(20)->get()
                ->map(fn ($d) => ['kind' => 'out', 'date' => $d->date, 'item' => $d])
                ->concat(OwnerRepayment::query()->with(['fund', 'drawing'])->latest('date')->latest('id')->limit(20)->get()
                    ->map(fn ($r) => ['kind' => 'in', 'date' => $r->date, 'item' => $r]))
                ->sortByDesc(fn ($row) => $row['date']->format('Y-m-d') . sprintf('%010d', $row['item']->id))
                ->take(20)->values();

            return view('business-finance.drawings.simple', [
                'period' => $month,
                'thisMonth' => (float) $profitLoss->ownerDrawings($month)->sum('amount'),
                'putBackThisMonth' => (float) $profitLoss->ownerRepayments($month)->sum('amount'),
                'sinceStart' => $profitLoss->netOwnerDrawings($sinceStart),
                'fresh' => $fresh,
                'loans' => $loans,
                'openLoans' => $loans->filter(fn ($d) => $d->outstanding() > 0)->values(),
                'owed' => (float) $loans->sum(fn ($d) => $d->outstanding()),
                'recent' => $recent,
                'businessCash' => $dashboard->businessCash(),
                'funds' => $reserves->summary(new Period(now()->year)),
                'allVehicles' => $businessVehicles->all(),
            ]);
        }

        $request->merge(['month' => $request->input('month', '')]);
        $period = Period::fromRequest($request);
        $drawings = $profitLoss->ownerDrawings($period);
        $pl = $profitLoss->build($businessVehicles->all(), $period);

        return view('business-finance.drawings.index', [
            'period' => $period,
            'drawings' => $drawings,
            'repayments' => $profitLoss->ownerRepayments($period),
            'cashGain' => $pl['total']['cash_net'],
            'funds' => $reserves->funds(),
            'allVehicles' => $businessVehicles->all(),
        ]);
    }

    public function store(Request $request, GrowthPlanner $planner)
    {
        $data = $request->validate([
            'date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:99999999'],
            'source' => ['required', 'in:cash,reserve'],
            'reserve_fund_id' => ['required_if:source,reserve', 'nullable', 'exists:bf_reserve_funds,id'],
            'purpose' => ['required', 'string', 'max:150'],
            'to_repay' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'reserve_fund_id.required_if' => 'Choose which reserve fund the money comes from.',
        ]);

        $planner->recordDrawing($data, $request->user()?->id);

        return back()->with('success', 'Owner withdrawal recorded.');
    }

    public function destroy(OwnerDrawing $drawing, GrowthPlanner $planner)
    {
        $planner->deleteDrawing($drawing);

        return back()->with('success', 'Owner withdrawal deleted.');
    }

    public function storeRepayment(Request $request, GrowthPlanner $planner)
    {
        $data = $request->validate([
            'owner_drawing_id' => ['nullable', 'exists:bf_owner_drawings,id'],
            'date' => ['required', 'date', 'before_or_equal:today'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:99999999'],
            'destination' => ['required', 'in:cash,reserve'],
            'reserve_fund_id' => ['required_if:destination,reserve', 'nullable', 'exists:bf_reserve_funds,id'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'reserve_fund_id.required_if' => 'Choose which savings fund the money goes back into.',
        ]);

        // A repayment linked to a loan can not be more than is still owed on it.
        if (!empty($data['owner_drawing_id'])) {
            $loan = OwnerDrawing::query()->with('repayments')->findOrFail($data['owner_drawing_id']);
            if ($loan->to_repay && (float) $data['amount'] > $loan->outstanding() + 0.005) {
                return back()->withInput()->withErrors(['amount' => 'Only LKR ' . number_format($loan->outstanding(), 2) . ' is still to be put back on that withdrawal.']);
            }
        }

        $planner->recordRepayment($data, $request->user()?->id);

        return back()->with('success', 'Money put back recorded.');
    }

    public function destroyRepayment(OwnerRepayment $repayment, GrowthPlanner $planner)
    {
        $planner->deleteRepayment($repayment);

        return back()->with('success', 'Money put back deleted.');
    }
}
