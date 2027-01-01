<?php

namespace App\Http\Controllers\Compliance;

use App\Http\Controllers\Controller;
use Feeder\Core\Models\User;
use Feeder\Core\Services\MonthlyOrderTarget\ResellerMonthlyOrderTargetReceiptService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MonthlyOrderTargetComplianceController extends Controller
{
    public function __construct(
        private readonly ResellerMonthlyOrderTargetReceiptService $receipts,
    ) {}

    public function show(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $user->loadMissing('company');

        $obligation = $user->company
            ? $this->receipts->openFineForCompany($user->company)
            : null;

        return view('pages.compliance.monthly-order-target', [
            'obligation' => $obligation,
            'latestReceipt' => $obligation?->latestReceipt,
            'company' => $user->company,
        ]);
    }

    public function upload(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->loadMissing('company');

        $request->validate([
            'receipt' => ['required', 'file', 'mimes:pdf,jpg,jpeg', 'max:10240', new \App\Rules\MaxImageFileSize],
        ]);

        $obligation = $user->company
            ? $this->receipts->openFineForCompany($user->company)
            : null;

        if ($obligation === null) {
            return redirect()
                ->route('compliance.show')
                ->withErrors(['receipt' => 'No unpaid monthly order-target fine was found.']);
        }

        $this->receipts->submitReceipt($obligation, $user, $request->file('receipt'));

        return redirect()
            ->route('compliance.show')
            ->with('success', 'Receipt uploaded and pending admin review. Your account stays suspended until approved or manually reactivated.');
    }
}
