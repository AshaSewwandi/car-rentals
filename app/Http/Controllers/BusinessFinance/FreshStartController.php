<?php

namespace App\Http\Controllers\BusinessFinance;

use App\Http\Controllers\Controller;
use App\Services\BusinessFinance\FreshStart;
use Illuminate\Http\Request;

/** Sets the date the business is managed fresh from. Old records are never changed. */
class FreshStartController extends Controller
{
    public function update(Request $request)
    {
        $data = $request->validate([
            'start_date' => ['required', 'date', 'before_or_equal:today'],
            'opening_cash' => ['required', 'numeric', 'min:0', 'max:999999999'],
        ], [
            'start_date.before_or_equal' => 'The fresh start date cannot be in the future.',
        ]);

        FreshStart::set($data['start_date'], (float) $data['opening_cash']);

        return redirect()->route('business-finance.dashboard')
            ->with('success', 'Fresh start set. Business Finance now counts only new money from ' . \Carbon\Carbon::parse($data['start_date'])->format('d M Y') . '.');
    }

    public function destroy()
    {
        FreshStart::clear();

        return redirect()->route('business-finance.dashboard')->with('success', 'Fresh start removed. All records are counted again.');
    }
}
