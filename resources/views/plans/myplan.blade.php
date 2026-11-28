@extends('layout.app')

@section('title', 'My Plan Details')

@section('content')
<style>
    /* Ensure modal close buttons always show cross icon clearly, with and without hover */
    .modal .btn-close-custom {
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        width: 32px !important;
        height: 32px !important;
        min-width: 32px !important;
        border-radius: 50% !important;
        border: none !important;
        outline: none !important;
        font-size: 15px !important;
        cursor: pointer !important;
        transition: all 0.2s ease-in-out !important;
        padding: 0 !important;
        line-height: 1 !important;
        text-decoration: none !important;
    }

    /* White close button variant (for colored/dark headers) */
    .modal .btn-close-custom.btn-close-white-style {
        background-color: rgba(255, 255, 255, 0.2) !important;
        color: #ffffff !important;
    }
    .modal .btn-close-custom.btn-close-white-style:hover {
        background-color: rgba(255, 255, 255, 0.35) !important;
        color: #ffffff !important;
        transform: scale(1.08);
    }

    /* Dark/Light close button variant (for white/light headers) */
    .modal .btn-close-custom.btn-close-dark-style {
        background-color: #f1f3f5 !important;
        color: #495057 !important;
    }
    .modal .btn-close-custom.btn-close-dark-style:hover {
        background-color: #e9ecef !important;
        color: #212529 !important;
        transform: scale(1.08);
    }
</style>
<div class="content">
    <div class="page-header d-flex justify-content-between align-items-center mb-4">
        <div class="page-title">
            <h4 style="font-weight: 700; color: #333; margin-bottom: 5px;">My Plan Details</h4>
            <h6 style="color: #777; font-weight: 400;">Overview of your active subscription plan and limits</h6>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <button type="button" class="btn text-white fw-semibold" style="background-color: #eb5e28; border-radius: 6px;" data-bs-toggle="modal" data-bs-target="#invoicesListModal">
                <i class="fas fa-file-pdf me-1"></i> Download Invoice
            </button>
            <button type="button" class="btn btn-outline-success fw-semibold" style="border-radius: 6px;" data-bs-toggle="modal" data-bs-target="#renewPlanModal">
                <i class="fas fa-sync-alt me-1"></i> Renew Plan
            </button>
            <!-- <button type="button" class="btn text-white fw-semibold" style="background: linear-gradient(135deg, #6366f1, #4f46e5); border-radius: 6px;" data-bs-toggle="modal" data-bs-target="#upgradePlanModal" onclick="loadUpgradePlans()">
                <i class="fas fa-arrow-up me-1"></i> Upgrade Plan
            </button> -->
            <button type="button" class="btn" data-bs-toggle="modal" data-bs-target="#planHistoryModal" style="color: #24355c; border: 1px solid #24355c; background-color: #fff; font-weight: 600; border-radius: 6px;">
                <i class="fas fa-history me-1"></i> Plan History
            </button>
            <a href="javascript:history.back()" class="btn" style="background-color: #d27936; color: #fff; font-weight: 600; border-radius: 6px;">
                <i class="fas fa-arrow-left me-1"></i> Back
            </a>
        </div>
    </div>

    @php
        $isTenantGst = (bool) (tenant('is_gst') || (tenant('gst_type') === 'withGst'));
        $tenantGstRate = (float) (tenant('gst_rate') ?? (tenant('gst_percentage') ?? 18));
        $suggestedEndDateRaw = $sched['suggested_end_date'] ?? null;
        $previousEndDateRaw = $sched['previous_end_date'] ?? ($plan->end_date ? \Carbon\Carbon::parse($plan->end_date)->format('Y-m-d') : \Carbon\Carbon::today()->format('Y-m-d'));
        $todayRaw = \Carbon\Carbon::today()->format('Y-m-d');
        $planDaysRemaining = 0;
        $isFutureOrToday = false;
        if ($plan->end_date) {
            $endDate = \Carbon\Carbon::parse($plan->end_date)->startOfDay();
            $now = \Carbon\Carbon::now()->startOfDay();
            $planDaysRemaining = $now->diffInDays($endDate, false); 
            $isFutureOrToday = $endDate->greaterThanOrEqualTo($now);
        }
        $currentCycle = strtolower(trim((string)($plan->duration ?? 'year')));

        $anchorService = app(\App\Services\BillingAnchorService::class);
        $sched = isset($renewalSchedule) && is_array($renewalSchedule)
            ? $renewalSchedule
            : $anchorService->calculateRenewalSchedule($plan);

        $anchorDay = $sched['billing_anchor_day'] ?? ($plan->billing_anchor_day ?? 1);
        $totalCycles = $sched['total_cycles'] ?? 1;
        $overdueCycles = $sched['overdue_cycles'] ?? 0;
        $unitRenewalPrice = $sched['unit_renewal_price'] ?? ($plan->renewal_price ?? ($plan->total_amount ?? $plan->price ?? 0));
        $totalRenewalPayable = $sched['expected_base_amount'] ?? ($unitRenewalPrice * $totalCycles);

        $extendedRenewalStartDate = ($plan->end_date && $isFutureOrToday)
            ? \Carbon\Carbon::parse($plan->end_date)->format('d-m-Y')
            : \Carbon\Carbon::today()->format('d-m-Y');
        $extendedRenewalDate = !empty($sched['suggested_end_date'])
            ? \Carbon\Carbon::parse($sched['suggested_end_date'])->format('d-m-Y')
            : ($plan->end_date ? \Carbon\Carbon::parse($plan->end_date)->addMonth()->format('d-m-Y') : \Carbon\Carbon::today()->addMonth()->format('d-m-Y'));

        $latestPayment = !empty($paymentHistory) && is_array($paymentHistory) ? ($paymentHistory[0] ?? null) : null;
        $latestTxnAmount = $latestPayment ? (float)($latestPayment['total_amount'] ?? $latestPayment['amount'] ?? 0) : 0;
        $displayRenewalMode = (!empty($latestPayment['anchor_mode']) && $latestPayment['anchor_mode'] === 'reset_anchor')
            ? 'Reset Anchor'
            : 'Keep Anchor';

        $displayRenewalAmount = ($latestTxnAmount > 0)
            ? $latestTxnAmount
            : (($totalRenewalPayable > 0)
                ? (float)$totalRenewalPayable
                : (($plan->renewal_price && (float)$plan->renewal_price > 0)
                    ? (float)$plan->renewal_price
                    : (float)($plan->total_amount ?? $plan->price ?? 0)));

        $effectiveBaseAmount = ($displayRenewalAmount > 0) ? $displayRenewalAmount : $totalRenewalPayable;
        $effectiveUnitPrice = ($unitRenewalPrice > 0) ? $unitRenewalPrice : ($effectiveBaseAmount / max(1, $totalCycles));
    @endphp

    <div class="card mb-4 border-0" style="background: linear-gradient(to right, #24355c, #d27936); color: white; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.1);">
        <div class="card-body p-4">
            <div class="d-flex justify-content-between align-items-center flex-wrap flex-md-nowrap gap-3">
                <div class="flex-grow-1" style="min-width: 0;">
                    <div class="d-flex align-items-center flex-wrap gap-2 mb-2">
                        <h2 class="mb-0 text-white me-2 text-capitalize" style="font-weight: 700;">{{ $plan->name }}</h2>
                        @if($planDaysRemaining <= 30)
                        <span class="badge rounded-pill" style="background-color: rgba(243, 156, 18, 0.2); color: #ffd166; border: 1px solid #ffd166; padding: 6px 12px; font-weight: 600;">
                            <i class="fas fa-exclamation-triangle me-1"></i> Expiring Soon ({{ $planDaysRemaining > 0 ? $planDaysRemaining . ' days left' : 'Expired' }})
                        </span>
                        @endif
                        <span class="badge rounded-pill" style="background-color: rgba(255, 255, 255, 0.15); color: #fff; border: 1px solid rgba(255, 255, 255, 0.3); padding: 6px 12px; font-weight: 600; font-size: 12px;">
                            Renewal Price: ₹{{ number_format($displayRenewalAmount, 2) }}
                        </span>
                    </div>

                    <p class="mb-3 text-capitalize" style="opacity: 0.85; font-size: 14px;">{{ $plan->subtitle ?? ('Purchased By ' . (auth()->user()->name ?? 'Radhi Lakhani')) }}</p>

                    <!-- Row 1: Dates & Anchor -->
                    <div class="d-flex gap-3 gap-md-4 flex-wrap align-items-center mb-2" style="font-size: 13px; font-weight: 500;">
                        <div><i class="far fa-calendar-alt" style="color: #ffd166;"></i> Start Date: <strong>{{ $plan->start_date ? \Carbon\Carbon::parse($plan->start_date)->format('d-m-Y') : 'N/A' }}</strong></div>
                        <div><i class="far fa-calendar-alt" style="color: #ffd166;"></i> End Date: <strong>{{ $plan->end_date ? \Carbon\Carbon::parse($plan->end_date)->format('d-m-Y') : 'N/A' }}</strong></div>
                        <div><i class="fas fa-anchor" style="color: #ffd166;"></i> Billing Anchor Day: <strong>{{ $anchorDay }}th of month</strong></div>
                        <div><i class="fas fa-calendar-check" style="color: #ffd166;"></i> New Renewal Date: <strong class="text-white">{{ $extendedRenewalDate }}</strong></div>
                    </div>

                    <!-- Row 2: Renewal Mode with Amount & Limits -->
                    <div class="d-flex gap-3 gap-md-4 flex-wrap align-items-center" style="font-size: 13px; font-weight: 500;">
                        <div>
                            <span class="badge rounded-pill" style="background: rgba(255, 209, 102, 0.25); color: #ffd166; border: 1px solid rgba(255, 209, 102, 0.45); padding: 5px 12px; font-size: 12px; font-weight: 600;">
                                <i class="fas fa-anchor me-1"></i> Renewal Mode: {{ $displayRenewalMode }} (₹{{ number_format($displayRenewalAmount, 2) }})
                            </span>
                        </div>
                        @if($plan->user_limit)
                        <div><i class="fas fa-users" style="color: #ffd166;"></i> User Limit: <strong>{{ $plan->user_limit }}</strong></div>
                        @endif
                        @if($plan->branch_limit)
                        <div><i class="fas fa-building" style="color: #ffd166;"></i> Branch Limit: <strong>{{ $plan->branch_limit }}</strong></div>
                        @endif
                    </div>
                </div>

                <!-- Right Total Amount Column (Locked to right side, never wraps) -->
                <div class="flex-shrink-0 text-center ms-md-3" style="background-color: rgba(255,255,255,0.15); padding: 18px 28px; border-radius: 10px; border: 1px solid rgba(255,255,255,0.15); min-width: 170px;">
                    <div style="font-size: 11px; text-transform: uppercase; letter-spacing: 1px; opacity: 0.85; margin-bottom: 5px; font-weight: 600;">Total Amount</div>
                    <h2 class="mb-1 text-white" style="font-weight: 700; font-size: 28px;">₹{{ number_format($plan->total_amount ?? ($plan->price ?? 0), 2) }}</h2>
                    <div style="font-size: 13px; color: #ffd166; font-weight: 500;">
                        @if($plan->duration == 'month')
                            1 Month
                        @elseif($plan->duration == 'year')
                            1 Year
                        @else
                            {{ $plan->duration }}
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-4" style="border-radius: 12px; border: 1px solid #f1f1f1 !important;">
        <div class="card-header bg-white border-bottom-0 pt-4 pb-2 px-4">
            <h5 style="font-weight: 700; color: #333; font-size: 16px;">
                <i class="fas fa-check-circle text-success me-2" style="font-size: 18px;"></i> Included Features
            </h5>
        </div>
        <div class="card-body p-4">
            <div class="row">
            @if(is_array($plan->features) && count($plan->features) > 0)
                @foreach($plan->features as $feature)
                    <div class="col-md-3 col-sm-6 mb-3">
                        <div class="p-3 h-100" style="background-color: #fafbfc; border-radius: 8px; border: 1px solid #f1f1f1; color: #555; font-weight: 500;">
                            <i class="fas fa-check text-success me-2" style="background-color: #e6f9ed; padding: 5px; border-radius: 50%; font-size: 10px;"></i> {{ $feature }}
                        </div>
                    </div>
                @endforeach
            @else
                <div class="col-md-12 mb-3">
                    <div class="p-3" style="background-color: #fafbfc; border-radius: 8px; border: 1px solid #f1f1f1; color: #555; font-weight: 500;">
                        <i class="fas fa-check text-success me-2" style="background-color: #e6f9ed; padding: 5px; border-radius: 50%; font-size: 10px;"></i> All standard features active for this plan.
                    </div>
                </div>
            @endif
            </div>
        </div>
    </div>

    <!-- Renew Plan Modal -->
    <div class="modal fade" id="renewPlanModal" tabindex="-1" aria-labelledby="renewPlanModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg" style="border-radius: 14px; overflow: hidden;">
                <div class="modal-header text-white" style="background: linear-gradient(135deg, #24355c, #2e4374); border-bottom: none; padding: 18px 24px;">
                    <div>
                        <h5 class="modal-title fw-bold" id="renewPlanModalLabel">
                            <i class="fas fa-sync-alt me-2 text-warning"></i> Renew Current Subscription
                        </h5>
                        <div class="small text-white-50">Plan: {{ $plan->name }} &nbsp;|&nbsp; Current Cycle: {{ ucfirst($plan->duration ?? 'Monthly') }}</div>
                    </div>
                    <button type="button" class="btn-close-custom btn-close-white-style" data-bs-dismiss="modal" aria-label="Close">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                <div class="modal-body p-4">
                    <!-- Billing Anchor & Renewal Mode Section (Matches Admin Setup Image) -->
                    <div class="mb-4">
                        <label class="form-label fw-bold text-dark mb-2" style="font-size: 14px;">
                            Billing Anchor & Renewal Mode
                        </label>
                        <div class="row g-2">
                            <div class="col-md-4">
                                <div class="renewal-mode-card active p-3 rounded-3 text-start position-relative" id="modeCardKeepAll" onclick="selectRenewalMode('keep_anchor_charge_all')" style="cursor: pointer; border: 2px solid #ea580c; background-color: #fff7ed; transition: all 0.2s;">
                                    <div class="fw-bold" style="color: #1e293b; font-size: 13.5px;">Keep Anchor (All)</div>
                                    <div class="small text-muted mt-1" style="font-size: 12px;">{{ $totalCycles }} cycle{{ $totalCycles > 1 ? 's' : '' }} · Day {{ $anchorDay }}</div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="renewal-mode-card p-3 rounded-3 text-start position-relative" id="modeCardNegotiate" onclick="selectRenewalMode('keep_anchor_negotiate')" style="cursor: pointer; border: 1.5px solid #e2e8f0; background-color: #ffffff; transition: all 0.2s;">
                                    <div class="fw-bold" style="color: #1e293b; font-size: 13.5px;">Keep Anchor (Negotiate)</div>
                                    <div class="small text-muted mt-1" style="font-size: 12px;">Waive cycles / discount</div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="renewal-mode-card p-3 rounded-3 text-start position-relative" id="modeCardReset" onclick="selectRenewalMode('reset_anchor')" style="cursor: pointer; border: 1.5px solid #e2e8f0; background-color: #ffffff; transition: all 0.2s;">
                                    <div class="fw-bold" style="color: #1e293b; font-size: 13.5px;">Reset Anchor</div>
                                    <div class="small text-muted mt-1" style="font-size: 12px;">Fresh start · Day {{ \Carbon\Carbon::today()->day }}</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Date Selection Row -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label text-muted small fw-semibold mb-1">Payment / Renewal Date</label>
                            <div class="input-group">
                                <input type="date" class="form-control" id="renewalDateInput" value="{{ $todayRaw }}" onchange="onRenewalDateChanged()">
                                <span class="input-group-text bg-white"><i class="far fa-calendar-alt text-muted"></i></span>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label text-muted small fw-semibold mb-1">New Validity End Date</label>
                            <div class="input-group">
                                <input type="date" class="form-control" id="newEndDateInput" value="{{ $suggestedEndDateRaw ?: \Carbon\Carbon::today()->addMonth()->format('Y-m-d') }}" onchange="recalculateTotals()" disabled>
                                <span class="input-group-text bg-white"><i class="far fa-calendar-alt text-muted"></i></span>
                            </div>
                        </div>
                    </div>

                    <!-- Pricing & Cycles Controls -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label text-muted small fw-semibold mb-1">Cycles to Charge</label>
                            <select class="form-select" id="cyclesChargedSelect" onchange="onCyclesChargedChanged()" disabled>
                                @for($i = 1; $i <= max(1, $totalCycles); $i++)
                                    <option value="{{ $i }}" {{ $i == $totalCycles ? 'selected' : '' }}>{{ $i }} of {{ $totalCycles }}</option>
                                @endfor
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label text-muted small fw-semibold mb-1">Discount (₹)</label>
                            <input type="number" step="any" min="0" class="form-control" id="discountInput" value="0" disabled oninput="onDiscountInputChanged()">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label text-muted small fw-semibold mb-1">Final Base (₹)</label>
                            <input type="number" step="any" min="0" class="form-control" id="finalBaseInput" value="{{ $effectiveBaseAmount }}" disabled oninput="onFinalBaseInputChanged()">
                        </div>
                    </div>

                    <!-- Unit Price & Payment Method -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label text-muted small fw-semibold mb-1">Unit Cycle Price</label>
                            <input type="text" class="form-control bg-light" readonly value="₹{{ number_format($effectiveUnitPrice, 2) }} / {{ ucfirst($plan->duration ?? 'Monthly') }}">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label text-muted small fw-semibold mb-1">Payment Method</label>
                            <select class="form-select" id="paymentMethodSelect" onchange="onPaymentMethodChanged()">
                                <option value="Razorpay" selected>Razorpay Gateway</option>
                                <option value="Cash">Cash / Offline</option>
                            </select>
                        </div>
                    </div>

                    <!-- Negotiation Notes / Reason (Optional or when exceptions occur) -->
                    <div class="mb-3 d-none" id="notesWrapper">
                        <label class="form-label text-muted small fw-semibold mb-1">Negotiation Notes / Exception Reason</label>
                        <textarea class="form-control" id="negotiationNotesInput" rows="2" placeholder="e.g. Waived 1 overdue month per admin approval"></textarea>
                    </div>

                    <!-- Summary & Tax Breakdown Box -->
                    <div class="bg-light rounded p-3 mb-3 border">
                        <div class="d-flex justify-content-between mb-1" style="font-size: 13.5px;">
                            <span class="text-muted">Calculated Base Amount:</span>
                            <span class="fw-semibold text-dark" id="displayBaseAmount">₹{{ number_format($effectiveBaseAmount, 2) }}</span>
                        </div>
                        <div class="d-flex justify-content-between mb-1 {{ $isTenantGst ? '' : 'd-none' }}" id="taxRow" style="font-size: 13.5px;">
                            <span class="text-muted">GST ({{ $tenantGstRate }}%):</span>
                            <span class="fw-semibold text-dark" id="displayTaxAmount">₹0.00</span>
                        </div>
                        <div class="d-flex justify-content-between mb-1 d-none text-success" id="discountRow" style="font-size: 13.5px;">
                            <span class="fw-semibold">Discount Applied:</span>
                            <span class="fw-bold" id="displayDiscountAmount">- ₹0.00</span>
                        </div>
                        <hr class="my-2">
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="fw-bold" style="font-size: 15px;">Total Payable:</span>
                            <span class="fw-bold fs-4" style="color: #ea580c;" id="displayTotalPayable">₹{{ number_format($effectiveBaseAmount, 2) }}</span>
                        </div>
                    </div>

                    <div class="alert alert-info py-2 px-3 small d-flex align-items-center mb-0" id="paymentHintAlert">
                        <i class="fas fa-shield-alt text-info me-2 fs-5"></i>
                        <span id="paymentHintText">Secure checkout powered by Razorpay. Plan updates immediately upon verification.</span>
                    </div>
                </div>
                <div class="modal-footer bg-light border-0 px-4 py-3">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn text-white fw-bold px-4" id="btnConfirmRenewal" style="background-color: #24355c;" onclick="processRenewalPayment()">
                        <span class="spinner-border spinner-border-sm me-1 d-none" id="renewalSpinner"></span>
                        <i class="fas fa-lock me-1"></i> <span id="btnPayText">Pay ₹{{ number_format($effectiveBaseAmount, 2) }} & Renew</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Upgrade Plan Modal -->
    <div class="modal fade" id="upgradePlanModal" tabindex="-1" aria-labelledby="upgradePlanModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg" style="border-radius: 14px; overflow: hidden;">
                <div class="modal-header text-white" style="background: linear-gradient(135deg, #4f46e5, #7c3aed); border-bottom: none; padding: 20px 24px;">
                    <div>
                        <h5 class="modal-title fw-bold" id="upgradePlanModalLabel">
                            <i class="fas fa-rocket me-2 text-warning"></i> Upgrade Your Plan
                        </h5>
                        <p class="mb-0 small text-white-50">Select a membership package to unlock higher user/branch limits and expanded modules.</p>
                    </div>
                    <button type="button" class="btn-close-custom btn-close-white-style" data-bs-dismiss="modal" aria-label="Close">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                <div class="modal-body p-4">
                    <div id="upgradeLoadingState" class="text-center py-5">
                        <div class="spinner-border text-primary" role="status"></div>
                        <p class="mt-3 text-muted">Fetching latest available plans from Super Admin...</p>
                    </div>

                    <div id="upgradeErrorState" class="alert alert-danger d-none" role="alert">
                        <i class="fas fa-exclamation-triangle me-2"></i> <span id="upgradeErrorMessage">Failed to load plans.</span>
                    </div>

                    <div id="upgradePlansContainer" class="row g-3 d-none">
                        <!-- Dynamically populated membership cards -->
                    </div>
                </div>
                <div class="modal-footer bg-light border-0 px-4 py-3">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Invoices List Modal (Triggered by "Download Invoice" button) -->
    <div class="modal fade" id="invoicesListModal" tabindex="-1" aria-labelledby="invoicesListModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg" style="border-radius: 14px; overflow: hidden;">
                <div class="modal-header text-white" style="background-color: #eb5e28; padding: 18px 24px;">
                    <div class="d-flex align-items-center">
                        <div class="rounded-circle p-2 bg-white bg-opacity-25 me-3 d-flex align-items-center justify-content-center" style="width: 44px; height: 44px;">
                            <i class="fas fa-file-invoice text-white fs-5"></i>
                        </div>
                        <div>
                            <h5 class="modal-title fw-bold text-white mb-0" id="invoicesListModalLabel">Download Subscription Invoices</h5>
                            <p class="mb-0 small text-white-50">Select and download tax invoices & receipts for all your plan purchases and renewals</p>
                        </div>
                    </div>
                    <button type="button" class="btn-close-custom btn-close-white-style" data-bs-dismiss="modal" aria-label="Close">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                <div class="modal-body p-4">
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th style="width: 140px;">Invoice / Order #</th>
                                    <th>Payment Date</th>
                                    <th>Plan / Description</th>
                                    <th>Type</th>
                                    <th>Amount Paid</th>
                                    <th>Status</th>
                                    <th class="text-center" style="width: 160px;">Download</th>
                                </tr>
                            </thead>
                            <tbody>
                                @if(!empty($paymentHistory) && count($paymentHistory) > 0)
                                    @foreach($paymentHistory as $tx)
                                        <tr>
                                            <td>
                                                <span class="badge bg-light text-dark border font-monospace">
                                                    {{ !empty($tx['id']) ? 'INV-' . \Carbon\Carbon::parse($tx['created_at'] ?? now())->format('Y') . '-' . str_pad((string)$tx['id'], 4, '0', STR_PAD_LEFT) : 'INV-CURRENT' }}
                                                </span>
                                            </td>
                                            <td>
                                                <strong>{{ !empty($tx['created_at']) ? \Carbon\Carbon::parse($tx['created_at'])->format('d M Y, h:i A') : 'N/A' }}</strong>
                                            </td>
                                            <td>
                                                <div class="fw-bold text-dark">{{ $plan->name ?? 'Subscription Plan' }}</div>
                                                <small class="text-muted">{{ $tx['description'] ?? ($tx['razorpay_order_id'] ?? 'Subscription') }}</small>
                                            </td>
                                            <td>
                                                <span class="badge {{ ($tx['payment_type'] ?? '') === 'renewal' ? 'bg-info text-white' : 'bg-primary text-white' }}" style="text-transform: uppercase;">
                                                    {{ $tx['payment_type'] ?? 'Purchase' }}
                                                </span>
                                            </td>
                                            <td class="fw-bold text-dark">
                                                ₹{{ number_format((float) ($tx['amount'] ?? 0), 2) }}
                                            </td>
                                            <td>
                                                @php
                                                    $st = strtolower(trim((string) ($tx['status'] ?? 'paid')));
                                                @endphp
                                                @if(in_array($st, ['paid', 'completed', 'success']))
                                                    <span class="badge bg-success"><i class="fas fa-check-circle me-1"></i> Paid</span>
                                                @elseif($st === 'pending')
                                                    <span class="badge bg-warning text-dark"><i class="fas fa-clock me-1"></i> Pending</span>
                                                @else
                                                    <span class="badge bg-danger"><i class="fas fa-times-circle me-1"></i> {{ ucfirst($st) }}</span>
                                                @endif
                                            </td>
                                            <td class="text-center">
                                                <a href="{{ route('plans.invoice.pdf', ['transaction_id' => $tx['id'] ?? null]) }}" target="_blank" class="btn btn-sm text-white fw-semibold" style="background-color: #eb5e28; border-radius: 6px; padding: 6px 14px;">
                                                    <i class="fas fa-download me-1"></i> Download PDF
                                                </a>
                                            </td>
                                        </tr>
                                    @endforeach
                                @else
                                    <tr>
                                        <td>
                                            <span class="badge bg-light text-dark border font-monospace">
                                                INV-{{ date('Y') }}-{{ str_pad((string)($plan->id ?? 1), 4, '0', STR_PAD_LEFT) }}
                                            </span>
                                        </td>
                                        <td><strong>{{ $plan->start_date ? \Carbon\Carbon::parse($plan->start_date)->format('d M Y') : date('d M Y') }}</strong></td>
                                        <td><div class="fw-bold text-dark">{{ $plan->name ?? 'Active Plan' }}</div></td>
                                        <td><span class="badge bg-primary text-white">PURCHASE</span></td>
                                        <td class="fw-bold text-dark">₹{{ number_format((float)($plan->total_amount ?? $plan->price ?? 0), 2) }}</td>
                                        <td><span class="badge bg-success"><i class="fas fa-check-circle me-1"></i> Active</span></td>
                                        <td class="text-center">
                                            <a href="{{ route('plans.invoice.pdf') }}" target="_blank" class="btn btn-sm text-white fw-semibold" style="background-color: #eb5e28; border-radius: 6px; padding: 6px 14px;">
                                                <i class="fas fa-download me-1"></i> Download PDF
                                            </a>
                                        </td>
                                    </tr>
                                @endif
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer bg-light border-0 px-4 py-3">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Plan History Modal -->
    <div class="modal fade" id="planHistoryModal" tabindex="-1" aria-labelledby="planHistoryModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <div class="modal-content border-0 shadow" style="border-radius: 12px;">
                <div class="modal-header border-bottom-0 pt-4 pb-2 px-4 d-flex justify-content-between align-items-center">
                    <h5 class="modal-title" id="planHistoryModalLabel" style="font-weight: 700; color: #333;"><i class="fas fa-history text-secondary me-2"></i> Plan & Payment History</h5>
                    <button type="button" class="btn-close-custom btn-close-dark-style" data-bs-dismiss="modal" aria-label="Close">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                <div class="modal-body p-4">
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Date</th>
                                    <th>Plan / Description</th>
                                    <th>Type</th>
                                    <th>Payment Method</th>
                                    <th>Amount</th>
                                    <th>Status</th>
                                    <th class="text-center" style="width: 100px;">Invoice / Receipt</th>
                                </tr>
                            </thead>
                            <tbody>
                                @if(!empty($paymentHistory) && count($paymentHistory) > 0)
                                    @foreach($paymentHistory as $tx)
                                        <tr>
                                            <td>
                                                <strong>{{ !empty($tx['created_at']) ? \Carbon\Carbon::parse($tx['created_at'])->format('d M Y, h:i A') : 'N/A' }}</strong>
                                            </td>
                                            <td>
                                                <div class="fw-bold text-dark">{{ $plan->name ?? 'Subscription Plan' }}</div>
                                                <small class="text-muted">{{ $tx['description'] ?? ($tx['razorpay_order_id'] ?? '-') }}</small>
                                            </td>
                                            <td>
                                                <span class="badge {{ ($tx['payment_type'] ?? '') === 'renewal' ? 'bg-info text-white' : 'bg-primary text-white' }}" style="text-transform: uppercase;">
                                                    {{ $tx['payment_type'] ?? 'Purchase' }}
                                                </span>
                                            </td>
                                            <td>
                                                <i class="fas fa-credit-card me-1 text-muted"></i> {{ $tx['payment_method'] ?? 'Razorpay' }}
                                            </td>
                                            <td class="fw-bold text-dark">
                                                ₹{{ number_format((float) ($tx['amount'] ?? 0), 2) }}
                                            </td>
                                            <td>
                                                @php
                                                    $st = strtolower(trim((string) ($tx['status'] ?? 'pending')));
                                                @endphp
                                                @if(in_array($st, ['paid', 'completed', 'success']))
                                                    <span class="badge bg-success"><i class="fas fa-check-circle me-1"></i> Paid</span>
                                                @elseif($st === 'pending')
                                                    <span class="badge bg-warning text-dark"><i class="fas fa-clock me-1"></i> Pending</span>
                                                @else
                                                    <span class="badge bg-danger"><i class="fas fa-times-circle me-1"></i> {{ ucfirst($st) }}</span>
                                                @endif
                                            </td>
                                            <td class="text-center">
                                                <a href="{{ route('plans.invoice.pdf', ['transaction_id' => $tx['id'] ?? null]) }}" target="_blank" class="btn btn-sm text-white" style="background-color: #eb5e28; border-radius: 4px; padding: 4px 10px;" title="Download PDF Invoice / Receipt">
                                                    <i class="fas fa-file-pdf me-1"></i> PDF
                                                </a>
                                            </td>
                                        </tr>
                                    @endforeach
                                @elseif(!empty($planHistory) && count($planHistory) > 0)
                                    @foreach($planHistory as $historyItem)
                                        <tr>
                                            <td>{{ $historyItem->created_at ? \Carbon\Carbon::parse($historyItem->created_at)->format('d M Y') : 'N/A' }}</td>
                                            <td>
                                                <div class="fw-bold">{{ $historyItem->name }}</div>
                                                <small class="text-muted">{{ $historyItem->start_date ? \Carbon\Carbon::parse($historyItem->start_date)->format('d-m-Y') : '-' }} to {{ $historyItem->end_date ? \Carbon\Carbon::parse($historyItem->end_date)->format('d-m-Y') : '-' }}</small>
                                            </td>
                                            <td><span class="badge bg-primary text-white">SUBSCRIPTION</span></td>
                                            <td>Online</td>
                                            <td class="fw-bold">₹{{ number_format($historyItem->total_amount ?? $historyItem->price ?? 0, 2) }}</td>
                                            <td>
                                                @if($historyItem->is_active)
                                                    <span class="badge bg-success">Active</span>
                                                @else
                                                    <span class="badge bg-secondary">Inactive</span>
                                                @endif
                                            </td>
                                            <td class="text-center">
                                                <a href="{{ route('plans.invoice.pdf', $historyItem->id) }}" target="_blank" class="btn btn-sm text-white" style="background-color: #eb5e28; border-radius: 4px; padding: 4px 10px;" title="Download PDF Invoice">
                                                    <i class="fas fa-file-pdf me-1"></i> PDF
                                                </a>
                                            </td>
                                        </tr>
                                    @endforeach
                                @else
                                    <tr>
                                        <td colspan="7" class="text-center py-4 text-muted">No plan payment history found.</td>
                                    </tr>
                                @endif
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

</div>
@endsection

@push('js')
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script>
    const currentPlanId = {{ $plan->id ?? 'null' }};
    const currentBillingDuration = '{{ strtolower(trim((string)($plan->duration ?? "month"))) }}';
    const unitPrice = {{ (float)$unitRenewalPrice }};
    const maxCycles = {{ max(1, (int)$totalCycles) }};
    const originalAnchorDay = {{ (int)$anchorDay }};
    const defaultSuggestedEndDate = '{{ $suggestedEndDateRaw ?: \Carbon\Carbon::today()->addMonth()->format("Y-m-d") }}';
    const todayDateStr = '{{ $todayRaw }}';
    const isTenantGst = {{ $isTenantGst ? 'true' : 'false' }};
    const tenantGstRate = {{ $tenantGstRate }};

    let activeRenewalMode = 'keep_anchor_charge_all';

    // Helper for SweetAlert
    function notifyAlert(icon, title, text, callback = null) {
        if (typeof Swal !== 'undefined') {
            Swal.fire({
                icon: icon,
                title: title,
                text: text,
                confirmButtonColor: '#24355c',
                confirmButtonText: 'OK'
            }).then(() => {
                if (callback) callback();
            });
        } else {
            alert(text);
            if (callback) callback();
        }
    }

    // Select Billing Anchor & Renewal Mode
    function selectRenewalMode(mode) {
        activeRenewalMode = mode;

        const cardAll = document.getElementById('modeCardKeepAll');
        const cardNeg = document.getElementById('modeCardNegotiate');
        const cardRst = document.getElementById('modeCardReset');

        const activeStyle = 'cursor: pointer; border: 2px solid #ea580c !important; background-color: #fff7ed !important; transition: all 0.2s;';
        const defaultStyle = 'cursor: pointer; border: 1.5px solid #e2e8f0 !important; background-color: #ffffff !important; transition: all 0.2s;';

        cardAll.style.cssText = (mode === 'keep_anchor_charge_all') ? activeStyle : defaultStyle;
        cardNeg.style.cssText = (mode === 'keep_anchor_negotiate') ? activeStyle : defaultStyle;
        cardRst.style.cssText = (mode === 'reset_anchor') ? activeStyle : defaultStyle;

        const cyclesSelect = document.getElementById('cyclesChargedSelect');
        const discountInput = document.getElementById('discountInput');
        const finalBaseInput = document.getElementById('finalBaseInput');
        const newEndDateInput = document.getElementById('newEndDateInput');
        const renewalDateInput = document.getElementById('renewalDateInput');
        const notesWrapper = document.getElementById('notesWrapper');

        if (mode === 'keep_anchor_charge_all') {
            cyclesSelect.value = maxCycles;
            cyclesSelect.disabled = true;
            discountInput.value = 0;
            discountInput.disabled = true;
            finalBaseInput.value = (unitPrice * maxCycles).toFixed(2);
            finalBaseInput.disabled = true;
            newEndDateInput.value = defaultSuggestedEndDate;
            newEndDateInput.disabled = true;
            renewalDateInput.value = todayDateStr;
            notesWrapper.classList.add('d-none');
        } else if (mode === 'keep_anchor_negotiate') {
            cyclesSelect.disabled = false;
            discountInput.disabled = false;
            finalBaseInput.disabled = false;
            newEndDateInput.disabled = false;
            notesWrapper.classList.remove('d-none');
        } else if (mode === 'reset_anchor') {
            cyclesSelect.value = 1;
            cyclesSelect.disabled = true;
            discountInput.value = 0;
            discountInput.disabled = false;
            finalBaseInput.value = unitPrice.toFixed(2);
            finalBaseInput.disabled = false;
            newEndDateInput.disabled = false;
            notesWrapper.classList.remove('d-none');

            // Reset Anchor sets new end date to renewalDate + 1 cycle
            computeResetAnchorEndDate();
        }

        recalculateTotals();
    }

    function computeResetAnchorEndDate() {
        const renDateStr = document.getElementById('renewalDateInput').value || todayDateStr;
        const d = new Date(renDateStr);
        if (currentBillingDuration.includes('year')) {
            d.setFullYear(d.getFullYear() + 1);
        } else {
            d.setMonth(d.getMonth() + 1);
        }
        const y = d.getFullYear();
        const m = String(d.getMonth() + 1).padStart(2, '0');
        const day = String(d.getDate()).padStart(2, '0');
        document.getElementById('newEndDateInput').value = `${y}-${m}-${day}`;
    }

    function onRenewalDateChanged() {
        if (activeRenewalMode === 'reset_anchor') {
            computeResetAnchorEndDate();
        }
        recalculateTotals();
    }

    function onCyclesChargedChanged() {
        const cycles = parseInt(document.getElementById('cyclesChargedSelect').value) || 1;
        const expectedBase = unitPrice * cycles;
        const discount = parseFloat(document.getElementById('discountInput').value) || 0;
        const finalBase = Math.max(0, expectedBase - discount);
        document.getElementById('finalBaseInput').value = finalBase.toFixed(2);
        recalculateTotals();
    }

    function onDiscountInputChanged() {
        const cycles = parseInt(document.getElementById('cyclesChargedSelect').value) || 1;
        const expectedBase = unitPrice * cycles;
        const discount = parseFloat(document.getElementById('discountInput').value) || 0;
        const finalBase = Math.max(0, expectedBase - discount);
        document.getElementById('finalBaseInput').value = finalBase.toFixed(2);
        recalculateTotals();
    }

    function onFinalBaseInputChanged() {
        const cycles = parseInt(document.getElementById('cyclesChargedSelect').value) || 1;
        const expectedBase = unitPrice * cycles;
        const finalBase = Math.max(0, parseFloat(document.getElementById('finalBaseInput').value) || 0);
        const discount = Math.max(0, expectedBase - finalBase);
        document.getElementById('discountInput').value = discount.toFixed(2);
        recalculateTotals();
    }

    function onPaymentMethodChanged() {
        recalculateTotals();
    }

    function recalculateTotals() {
        const finalBase = Math.max(0, parseFloat(document.getElementById('finalBaseInput').value) || 0);
        const discount = Math.max(0, parseFloat(document.getElementById('discountInput').value) || 0);
        const taxAmount = isTenantGst ? Math.round((finalBase * tenantGstRate / 100) * 100) / 100 : 0;
        const totalPayable = Math.round((finalBase + taxAmount) * 100) / 100;
        const method = document.getElementById('paymentMethodSelect').value;

        document.getElementById('displayBaseAmount').textContent = '₹' + finalBase.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});
        
        if (isTenantGst) {
            document.getElementById('displayTaxAmount').textContent = '₹' + taxAmount.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});
        }

        const discountRow = document.getElementById('discountRow');
        if (discount > 0) {
            discountRow.classList.remove('d-none');
            document.getElementById('displayDiscountAmount').textContent = '- ₹' + discount.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});
        } else {
            discountRow.classList.add('d-none');
        }

        document.getElementById('displayTotalPayable').textContent = '₹' + totalPayable.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});

        const btnPayText = document.getElementById('btnPayText');
        const hintText = document.getElementById('paymentHintText');

        if (method === 'Cash') {
            btnPayText.textContent = 'Confirm Cash Renewal (₹' + totalPayable.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + ')';
            hintText.textContent = 'Direct offline/cash renewal confirmation. Plan updates immediately upon submitting.';
        } else {
            btnPayText.textContent = 'Pay ₹' + totalPayable.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + ' & Renew';
            hintText.textContent = 'Secure checkout powered by Razorpay. Plan updates immediately upon verification.';
        }
    }

    // 1. Process Plan Renewal (Razorpay or Direct Cash)
    function processRenewalPayment() {
        const btn = document.getElementById('btnConfirmRenewal');
        const spinner = document.getElementById('renewalSpinner');
        
        const cyclesCharged = parseInt(document.getElementById('cyclesChargedSelect').value) || 1;
        const discount = parseFloat(document.getElementById('discountInput').value) || 0;
        const finalBase = parseFloat(document.getElementById('finalBaseInput').value) || 0;
        const taxAmount = isTenantGst ? Math.round((finalBase * tenantGstRate / 100) * 100) / 100 : 0;
        const totalPayable = Math.round((finalBase + taxAmount) * 100) / 100;
        const renewalDate = document.getElementById('renewalDateInput').value || todayDateStr;
        const newEndDate = document.getElementById('newEndDateInput').value || defaultSuggestedEndDate;
        const notes = document.getElementById('negotiationNotesInput').value;
        const paymentMethod = document.getElementById('paymentMethodSelect').value;

        btn.disabled = true;
        spinner.classList.remove('d-none');

        // Direct Cash / Offline Payment Flow
        if (paymentMethod === 'Cash') {
            fetch("{{ route('plans.processRenewalDirect') }}", {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({
                    amount: totalPayable,
                    total_amount: totalPayable,
                    base_amount: finalBase,
                    tax_amount: taxAmount,
                    unit_amount: unitPrice,
                    discount_amount: discount,
                    cycles_count: maxCycles,
                    cycles_charged: cyclesCharged,
                    anchor_mode: activeRenewalMode,
                    renewal_date: renewalDate,
                    new_end_date: newEndDate,
                    payment_method: 'Cash',
                    notes: notes || 'Cash renewal via Client Portal'
                })
            })
            .then(res => res.json())
            .then(data => {
                btn.disabled = false;
                spinner.classList.add('d-none');

                if (data.success) {
                    notifyAlert('success', 'Renewal Confirmed!', data.message || 'Subscription renewed successfully.', function() {
                        window.location.reload();
                    });
                } else {
                    notifyAlert('error', 'Renewal Failed', data.message || 'Failed to process renewal.');
                }
            })
            .catch(err => {
                btn.disabled = false;
                spinner.classList.add('d-none');
                notifyAlert('error', 'Renewal Error', 'Error processing renewal: ' + err.message);
            });
            return;
        }

        // Razorpay Payment Gateway Flow
        fetch("{{ route('plans.razorpay.createOrder') }}", {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            body: JSON.stringify({
                amount: totalPayable,
                payment_type: 'renewal',
                cycles_count: maxCycles,
                cycles_charged: cyclesCharged,
                anchor_mode: activeRenewalMode,
                renewal_date: renewalDate,
                new_end_date: newEndDate,
                discount_amount: discount,
                notes: notes,
                description: 'Plan Renewal: {{ addslashes($plan->name ?? "Subscription") }}'
            })
        })
        .then(res => res.json())
        .then(data => {
            btn.disabled = false;
            spinner.classList.add('d-none');

            if (!data.success || !data.order) {
                if (data.message && data.message.includes('credentials not configured')) {
                    notifyAlert('warning', 'Super Admin Notice', 'Razorpay credentials (Key ID and Secret) have not been entered into Super Admin Settings yet. Please configure your Razorpay Key ID and Key Secret in Super Admin Panel -> Settings -> Gateway / Razorpay Settings.');
                } else {
                    notifyAlert('error', 'Initialization Failed', data.message || 'Failed to initialize payment gateway.');
                }
                return;
            }

            const order = data.order;
            const options = {
                key: order.key || order.key_id,
                amount: order.amount,
                currency: order.currency || 'INR',
                name: order.name || 'Plan Renewal',
                description: order.description || 'Renewing active subscription',
                order_id: order.id || order.order_id,
                prefill: order.prefill || {},
                theme: { color: '#24355c' },
                modal: {
                    ondismiss: function() {
                        console.log('Payment modal dismissed by user.');
                    }
                },
                handler: function(response) {
                    verifyPayment({
                        razorpay_order_id: response.razorpay_order_id,
                        razorpay_payment_id: response.razorpay_payment_id,
                        razorpay_signature: response.razorpay_signature,
                        payment_type: 'renewal',
                        amount: totalPayable,
                        billing_cycle: currentBillingDuration,
                        anchor_mode: activeRenewalMode,
                        renewal_date: renewalDate,
                        new_end_date: newEndDate,
                        cycles_count: maxCycles,
                        cycles_charged: cyclesCharged,
                        discount_amount: discount,
                        notes: notes
                    });
                }
            };

            const rzp = new Razorpay(options);
            rzp.on('payment.failed', function(response) {
                notifyAlert('error', 'Payment Failed', response.error.description || 'Transaction declined.');
            });
            rzp.open();
        })
        .catch(err => {
            btn.disabled = false;
            spinner.classList.add('d-none');
            notifyAlert('error', 'Payment Error', 'Error initializing payment: ' + err.message);
        });
    }

    // 2. Load Upgrade Plans dynamically from Super Admin
    function loadUpgradePlans() {
        const loadingState = document.getElementById('upgradeLoadingState');
        const errorState = document.getElementById('upgradeErrorState');
        const container = document.getElementById('upgradePlansContainer');

        loadingState.classList.remove('d-none');
        errorState.classList.add('d-none');
        container.classList.add('d-none');
        container.innerHTML = '';

        fetch("{{ route('plans.upgrade.options') }}", {
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
        .then(async res => {
            const text = await res.text();
            try {
                return JSON.parse(text);
            } catch (e) {
                throw new Error('Server returned HTML instead of JSON: ' + (text.substring(0, 150) || 'Unknown response'));
            }
        })
        .then(res => {
            loadingState.classList.add('d-none');
            const plans = res.available_plans || res.data || [];
            if (!res.success || plans.length === 0) {
                errorState.classList.remove('d-none');
                document.getElementById('upgradeErrorMessage').textContent = res.message || 'No upgrade plans available at this time.';
                return;
            }

            container.classList.remove('d-none');
            plans.forEach(membership => {
                let amount = 0;
                let renewalAmount = 0;
                let cycleTitle = membership.billing_title || membership.billing_cycle || 'Yearly';

                if (typeof membership.amount === 'object' && membership.amount !== null) {
                    amount = membership.amount.yearly || membership.amount.monthly || Object.values(membership.amount)[0] || 0;
                } else if (Array.isArray(membership.amount)) {
                    amount = membership.amount[0] || 0;
                } else {
                    amount = parseFloat(membership.amount || 0);
                }

                if (typeof membership.renewal_amount === 'object' && membership.renewal_amount !== null) {
                    renewalAmount = membership.renewal_amount.yearly || membership.renewal_amount.monthly || Object.values(membership.renewal_amount)[0] || 0;
                } else if (Array.isArray(membership.renewal_amount)) {
                    renewalAmount = membership.renewal_amount[0] || 0;
                } else {
                    renewalAmount = parseFloat(membership.renewal_amount || 0);
                }

                let modules = membership.project_modules_data || [];

                let modulesHtml = '';
                if (modules.length > 0) {
                    modulesHtml = modules.slice(0, 5).map(m => `
                        <div class="small text-muted mb-1">
                            <i class="fas fa-check text-success me-1"></i> ${m.name || m}
                        </div>
                    `).join('');
                    if (modules.length > 5) {
                        modulesHtml += `<div class="small text-primary fw-semibold">+ ${modules.length - 5} more modules</div>`;
                    }
                } else {
                    modulesHtml = '<div class="small text-muted">All standard modules included</div>';
                }

                const cardHtml = `
                    <div class="col-md-4 col-sm-6">
                        <div class="card h-100 border shadow-sm" style="border-radius: 12px; transition: transform 0.2s, box-shadow 0.2s;">
                            <div class="card-body p-4 d-flex flex-column">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <h5 class="fw-bold mb-0 text-dark">${membership.plan_name}</h5>
                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1">Upgrade</span>
                                </div>
                                <div class="my-3">
                                    <span class="fs-2 fw-bold text-dark">₹${parseFloat(amount || 0).toLocaleString('en-IN', {minimumFractionDigits: 2})}</span>
                                    <span class="text-muted small">/ ${cycleTitle}</span>
                                    ${renewalAmount ? `<div class="text-muted small mt-1">Renewal at ₹${parseFloat(renewalAmount).toLocaleString('en-IN', {minimumFractionDigits: 2})}</div>` : ''}
                                </div>
                                <hr class="my-2">
                                <div class="mb-3">
                                    <div class="small text-dark fw-semibold mb-2"><i class="fas fa-users text-primary me-2"></i> Users: ${membership.max_user || 'Unlimited'}</div>
                                    <div class="small text-dark fw-semibold mb-2"><i class="fas fa-building text-primary me-2"></i> Branches: ${membership.max_branch || 'Unlimited'}</div>
                                </div>
                                <div class="mb-4 flex-grow-1">
                                    <div class="small fw-bold text-uppercase text-muted mb-2" style="letter-spacing: 0.5px;">Included Modules</div>
                                    ${modulesHtml}
                                </div>
                                <button type="button" class="btn text-white w-100 fw-bold mt-auto" style="background: linear-gradient(135deg, #4f46e5, #7c3aed); border-radius: 8px;" onclick="processUpgradePayment(${membership.id}, ${parseFloat(amount || 0)}, '${membership.plan_name}', '${cycleTitle}')">
                                    <i class="fas fa-arrow-up me-1"></i> Choose & Pay
                                </button>
                            </div>
                        </div>
                    </div>
                `;
                container.insertAdjacentHTML('beforeend', cardHtml);
            });
        })
        .catch(err => {
            loadingState.classList.add('d-none');
            errorState.classList.remove('d-none');
            document.getElementById('upgradeErrorMessage').textContent = 'Error contacting Super Admin: ' + err.message;
        });
    }

    // 3. Process Upgrade Payment with Razorpay
    function processUpgradePayment(membershipId, amount, planName, cycle) {
        fetch("{{ route('plans.razorpay.createOrder') }}", {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            body: JSON.stringify({
                amount: amount,
                payment_type: 'upgrade',
                membership_id: membershipId,
                billing_cycle: cycle,
                description: 'Upgrade Plan to ' + planName
            })
        })
        .then(res => res.json())
        .then(data => {
            if (!data.success || !data.order) {
                notifyAlert('error', 'Upgrade Error', data.message || 'Failed to initialize payment gateway.');
                return;
            }

            const order = data.order;
            const options = {
                key: order.key || order.key_id,
                amount: order.amount,
                currency: order.currency || 'INR',
                name: 'Upgrade to ' + planName,
                description: 'Subscription Plan Upgrade',
                order_id: order.id || order.order_id,
                prefill: order.prefill || {},
                theme: { color: '#4f46e5' },
                modal: {
                    ondismiss: function() {
                        console.log('Upgrade payment modal closed.');
                    }
                },
                handler: function(response) {
                    verifyPayment({
                        razorpay_order_id: response.razorpay_order_id,
                        razorpay_payment_id: response.razorpay_payment_id,
                        razorpay_signature: response.razorpay_signature,
                        payment_type: 'upgrade',
                        amount: amount,
                        membership_id: membershipId,
                        billing_cycle: cycle
                    });
                }
            };

            const rzp = new Razorpay(options);
            rzp.on('payment.failed', function(response) {
                notifyAlert('error', 'Payment Failed', response.error.description || 'Transaction declined.');
            });
            rzp.open();
        })
        .catch(err => {
            notifyAlert('error', 'Upgrade Error', 'Error initiating upgrade payment: ' + err.message);
        });
    }

    // 4. Verify payment with client backend + Super Admin API
    function verifyPayment(paymentDetails) {
        // Show loading overlay
        const loadingDiv = document.createElement('div');
        loadingDiv.id = 'paymentVerifyingOverlay';
        loadingDiv.style.position = 'fixed';
        loadingDiv.style.top = '0';
        loadingDiv.style.left = '0';
        loadingDiv.style.width = '100vw';
        loadingDiv.style.height = '100vh';
        loadingDiv.style.backgroundColor = 'rgba(0,0,0,0.7)';
        loadingDiv.style.display = 'flex';
        loadingDiv.style.flexDirection = 'column';
        loadingDiv.style.alignItems = 'center';
        loadingDiv.style.justifyContent = 'center';
        loadingDiv.style.zIndex = '99999';
        loadingDiv.innerHTML = `
            <div class="spinner-border text-light mb-3" style="width: 3rem; height: 3rem;" role="status"></div>
            <h4 class="text-white fw-bold">Verifying Payment & Syncing Subscription...</h4>
            <p class="text-white-50">Please do not refresh or close the page.</p>
        `;
        document.body.appendChild(loadingDiv);

        fetch("{{ route('plans.razorpay.verify') }}", {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            body: JSON.stringify(paymentDetails)
        })
        .then(res => res.json())
        .then(data => {
            const overlay = document.getElementById('paymentVerifyingOverlay');
            if (overlay) overlay.remove();

            if (data.success) {
                notifyAlert('success', 'Payment Successful!', data.message || 'Payment successfully verified! Your subscription is now updated.', function() {
                    window.location.reload();
                });
            } else {
                notifyAlert('error', 'Verification Failed', data.message || 'Could not verify payment.');
            }
        })
        .catch(err => {
            const overlay = document.getElementById('paymentVerifyingOverlay');
            if (overlay) overlay.remove();
            notifyAlert('error', 'Verification Error', 'Payment verification error: ' + err.message);
        });
    }
</script>
@endpush

