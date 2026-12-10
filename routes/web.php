<?php

use App\Http\Controllers\AgreementController;
use App\Http\Controllers\AvailabilityCheckController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\BudgetController;
use App\Http\Controllers\BudgetReportController;
use App\Http\Controllers\BusinessFinance;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\FleetController;
use App\Http\Controllers\GpsLogController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PartnerRecruitmentController;
use App\Http\Controllers\PermissionManagementController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RentRequestController;
use App\Http\Controllers\RentalTripController;
use App\Http\Controllers\CustomerSupportRequestController;
use App\Http\Controllers\UserManagementController;
use App\Http\Controllers\VehicleController;
use App\Http\Controllers\VehicleMaintenanceController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'home'])->name('home');
Route::view('/blogs', 'blogs')->middleware('auth')->name('blogs');
Route::view('/terms-of-service', 'terms-of-service')->name('terms-of-service');
Route::view('/privacy-policy', 'privacy-policy')->name('privacy-policy');
Route::get('/fleet', [FleetController::class, 'index'])->name('fleet.index');
Route::get('/fleet/{vehicle}', [FleetController::class, 'show'])->name('fleet.show');
Route::get('/airport-hires', [HomeController::class, 'airportHires'])->name('airport-hires.index');
Route::get('/short-term-rentals', [HomeController::class, 'shortTermRentals'])->name('short-term-rentals.index');
Route::get('/long-term-rentals', [HomeController::class, 'longTermRentals'])->name('long-term-rentals.index');
Route::get('/medical-transport', [HomeController::class, 'medicalTransport'])->name('medical-transport.index');
Route::get('/group-packages', [HomeController::class, 'groupPackages'])->name('group-packages.index');
Route::get('/pricing', [HomeController::class, 'pricingIndex'])->name('pricing.index');
Route::get('/booking/confirm', [BookingController::class, 'create'])->name('booking.confirm');
Route::post('/booking/confirm', [BookingController::class, 'store'])->name('booking.store');
Route::get('/booking/{booking}/success', [BookingController::class, 'success'])->name('booking.success');
Route::get('/booking/{booking}/cancel', [BookingController::class, 'cancel'])->name('booking.cancel');
Route::post('/support-requests', [CustomerSupportRequestController::class, 'store'])->name('support-requests.store');
Route::post('/airport-hires/support', [CustomerSupportRequestController::class, 'store'])->name('airport-hires.support.store');
Route::post('/long-term-rentals/inquiry', [CustomerSupportRequestController::class, 'storeLongTerm'])->name('long-term-rentals.inquiry.store');
Route::get('/request-trip', [RentRequestController::class, 'create'])->name('rent-requests.create');
Route::post('/rent-requests', [RentRequestController::class, 'store'])->name('rent-requests.store');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.submit');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->name('register.submit');
    Route::get('/partner-recruitment', [PartnerRecruitmentController::class, 'create'])->name('partner-recruitment.create');
    Route::post('/partner-recruitment', [PartnerRecruitmentController::class, 'store'])->name('partner-recruitment.store');
});

Route::middleware('auth')->group(function () {
    Route::get('/customer/dashboard', [HomeController::class, 'customerDashboard'])
        ->middleware('role:customer')
        ->name('customer.dashboard');

    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/profile/bookings/{booking}/cancel', [ProfileController::class, 'cancelBooking'])->name('profile.bookings.cancel');
    Route::get('/profile/bookings/{booking}/invoice/pdf', [ProfileController::class, 'invoicePdf'])->name('profile.bookings.invoice-pdf');

    Route::get('/dashboard', [DashboardController::class, 'index'])->middleware('permission:dashboard')->name('dashboard');
    Route::get('/dashboard/report', [DashboardController::class, 'report'])->middleware(['permission:dashboard', 'role:admin'])->name('dashboard.report');
    Route::middleware('permission:vehicles')->group(function () {
        Route::get('/vehicles', [VehicleController::class, 'index'])->name('vehicles.index');
        Route::get('/vehicle-pricings', [VehicleController::class, 'pricingIndex'])->name('vehicle-pricings.index');
    });
    Route::middleware(['role:super_admin', 'permission:vehicles'])->group(function () {
        Route::post('/vehicles', [VehicleController::class, 'store'])->name('vehicles.store');
        Route::put('/vehicles/{vehicle}', [VehicleController::class, 'update'])->name('vehicles.update');
        Route::patch('/vehicles/{vehicle}/renewal', [VehicleController::class, 'updateRenewal'])->name('vehicles.renewal.update');
        Route::delete('/vehicles/{vehicle}', [VehicleController::class, 'destroy'])->name('vehicles.destroy');
        Route::post('/vehicle-pricings', [VehicleController::class, 'storePricing'])->name('vehicle-pricings.store');
        Route::put('/vehicle-pricings/{vehiclePricing}', [VehicleController::class, 'updatePricing'])->name('vehicle-pricings.update');
        Route::delete('/vehicle-pricings/{vehiclePricing}', [VehicleController::class, 'destroyPricing'])->name('vehicle-pricings.destroy');
    });

    Route::middleware('permission:payments')->group(function () {
        Route::get('/payments', [PaymentController::class, 'index'])->name('payments.index');
    });
    Route::middleware(['role:super_admin', 'permission:payments'])->group(function () {
        Route::post('/payments/bank-details', [PaymentController::class, 'updateBankDetails'])->name('payments.bank-details.update');
        Route::post('/payments', [PaymentController::class, 'store'])->name('payments.store');
        Route::post('/payments/{payment}/paid', [PaymentController::class, 'markPaid'])->name('payments.paid');
        Route::put('/payments/{payment}', [PaymentController::class, 'update'])->name('payments.update');
        Route::delete('/payments/{payment}', [PaymentController::class, 'destroy'])->name('payments.destroy');
    });

    Route::middleware('permission:customers')->group(function () {
        Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
    });
    Route::middleware(['role:super_admin', 'permission:customers'])->group(function () {
        Route::post('/customers', [CustomerController::class, 'store'])->name('customers.store');
        Route::put('/customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
        Route::delete('/customers/{customer}', [CustomerController::class, 'destroy'])->name('customers.destroy');
    });

    Route::middleware('permission:expenses')->group(function () {
        Route::get('/expenses', [ExpenseController::class, 'index'])->name('expenses.index');
    });
    Route::middleware(['role:super_admin', 'permission:expenses'])->group(function () {
        Route::post('/expenses', [ExpenseController::class, 'store'])->name('expenses.store');
        Route::put('/expenses/{expense}', [ExpenseController::class, 'update'])->name('expenses.update');
        Route::delete('/expenses/{expense}', [ExpenseController::class, 'destroy'])->name('expenses.destroy');
    });

    Route::middleware('permission:budget')->group(function () {
        Route::get('/budget', [BudgetController::class, 'index'])->name('budget.index');
        Route::get('/budget/history', [BudgetController::class, 'history'])->name('budget.history');
        Route::get('/budget/report/history', [BudgetReportController::class, 'history'])->name('budget.report-history');
        Route::get('/budget/analysis', [BudgetReportController::class, 'analysis'])->name('budget.analysis');
        Route::get('/budget/{month}', [BudgetController::class, 'show'])->where('month', '\d{4}-\d{2}')->name('budget.show');
        Route::get('/budget/{month}/report', [BudgetReportController::class, 'month'])->where('month', '\d{4}-\d{2}')->name('budget.report');
        Route::get('/budget/{month}/compare/{other}/report', [BudgetReportController::class, 'compare'])->where(['month' => '\d{4}-\d{2}', 'other' => '\d{4}-\d{2}'])->name('budget.compare-report');
    });
    Route::middleware(['role:super_admin', 'permission:budget'])->group(function () {
        Route::post('/budget/{month}/entries', [BudgetController::class, 'storeEntry'])->where('month', '\d{4}-\d{2}')->name('budget.entries.store');
        Route::delete('/budget/entries/{entry}', [BudgetController::class, 'destroyEntry'])->name('budget.entries.destroy');
        Route::post('/budget/{month}/incomes', [BudgetController::class, 'storeIncome'])->where('month', '\d{4}-\d{2}')->name('budget.incomes.store');
        Route::put('/budget/incomes/{income}', [BudgetController::class, 'updateIncome'])->name('budget.incomes.update');
        Route::delete('/budget/incomes/{income}', [BudgetController::class, 'destroyIncome'])->name('budget.incomes.destroy');
    });
    // Main and sub categories: admins and super admins (budget amounts stay super admin only, checked in the controller).
    Route::middleware(['role:admin', 'permission:budget'])->group(function () {
        Route::post('/budget/{month}/groups', [BudgetController::class, 'storeGroup'])->where('month', '\d{4}-\d{2}')->name('budget.groups.store');
        Route::post('/budget/{month}/sync-plan', [BudgetController::class, 'syncPlan'])->where('month', '\d{4}-\d{2}')->name('budget.sync-plan');
        Route::put('/budget/groups/{group}', [BudgetController::class, 'updateGroup'])->name('budget.groups.update');
        Route::delete('/budget/groups/{group}', [BudgetController::class, 'destroyGroup'])->name('budget.groups.destroy');
        Route::post('/budget/groups/{group}/categories', [BudgetController::class, 'storeCategory'])->name('budget.categories.store');
        Route::put('/budget/categories/{category}', [BudgetController::class, 'updateCategory'])->name('budget.categories.update');
        Route::delete('/budget/categories/{category}', [BudgetController::class, 'destroyCategory'])->name('budget.categories.destroy');
    });

    // R&A Business Finance: business vehicles CAK-8043, CAK-9792, CAK-9010 only.
    Route::prefix('business-finance')->name('business-finance.')->group(function () {
        Route::middleware(['role:admin', 'permission:business_finance'])->group(function () {
            Route::get('/', [BusinessFinance\DashboardController::class, 'index'])->name('dashboard');
            Route::get('/vehicles/{vehicle}', [BusinessFinance\VehicleFinanceController::class, 'show'])->whereNumber('vehicle')->name('vehicles.show');
            Route::get('/reserves', [BusinessFinance\ReserveController::class, 'index'])->name('reserves.index');
            Route::get('/renewals', [BusinessFinance\RenewalController::class, 'index'])->name('renewals.index');
            Route::get('/growth', [BusinessFinance\GrowthController::class, 'index'])->name('growth.index');
            Route::get('/drawings', [BusinessFinance\DrawingController::class, 'index'])->name('drawings.index');
        });
        Route::middleware(['role:super_admin', 'permission:business_finance'])->group(function () {
            Route::post('/reserves/movements', [BusinessFinance\ReserveController::class, 'storeMovement'])->name('reserves.movements.store');
            Route::delete('/reserves/movements/{movement}', [BusinessFinance\ReserveController::class, 'destroyMovement'])->name('reserves.movements.destroy');
            Route::put('/reserves/funds/{fund}', [BusinessFinance\ReserveController::class, 'updateFund'])->name('reserves.funds.update');
            Route::put('/renewals/settings/{vehicle}', [BusinessFinance\RenewalController::class, 'updateSettings'])->whereNumber('vehicle')->name('renewals.settings.update');
            Route::post('/renewals/renewed/{vehicle}', [BusinessFinance\RenewalController::class, 'markRenewed'])->whereNumber('vehicle')->name('renewals.renewed');
            Route::post('/renewals/vehicles', [BusinessFinance\RenewalController::class, 'addVehicle'])->name('renewals.vehicles.add');
            Route::delete('/renewals/vehicles/{vehicle}', [BusinessFinance\RenewalController::class, 'removeVehicle'])->whereNumber('vehicle')->name('renewals.vehicles.remove');
            Route::post('/growth/plans', [BusinessFinance\GrowthController::class, 'storePlan'])->name('growth.plans.store');
            Route::put('/growth/plans/{plan}', [BusinessFinance\GrowthController::class, 'updatePlan'])->name('growth.plans.update');
            Route::delete('/growth/plans/{plan}', [BusinessFinance\GrowthController::class, 'destroyPlan'])->name('growth.plans.destroy');
            Route::post('/growth/plans/{plan}/purchase', [BusinessFinance\GrowthController::class, 'markPurchased'])->name('growth.plans.purchase');
            Route::post('/growth/plans/{plan}/installments', [BusinessFinance\GrowthController::class, 'storeInstallment'])->name('growth.installments.store');
            Route::delete('/growth/installments/{payment}', [BusinessFinance\GrowthController::class, 'destroyInstallment'])->name('growth.installments.destroy');
            Route::put('/fresh-start', [BusinessFinance\FreshStartController::class, 'update'])->name('fresh-start.update');
            Route::delete('/fresh-start', [BusinessFinance\FreshStartController::class, 'destroy'])->name('fresh-start.destroy');
            Route::post('/drawings', [BusinessFinance\DrawingController::class, 'store'])->name('drawings.store');
            Route::delete('/drawings/{drawing}', [BusinessFinance\DrawingController::class, 'destroy'])->name('drawings.destroy');
            Route::post('/drawings/repayments', [BusinessFinance\DrawingController::class, 'storeRepayment'])->name('drawings.repayments.store');
            Route::delete('/drawings/repayments/{repayment}', [BusinessFinance\DrawingController::class, 'destroyRepayment'])->name('drawings.repayments.destroy');
        });
    });

    Route::middleware('permission:vehicle_maintenance')->group(function () {
        Route::get('/vehicle-maintenance', [VehicleMaintenanceController::class, 'index'])->name('vehicle-maintenance.index');
        Route::get('/vehicle-maintenance/export/pdf', [VehicleMaintenanceController::class, 'exportPdf'])->name('vehicle-maintenance.export-pdf');
    });
    Route::middleware(['role:super_admin', 'permission:vehicle_maintenance'])->group(function () {
        Route::post('/vehicle-maintenance', [VehicleMaintenanceController::class, 'store'])->name('vehicle-maintenance.store');
        Route::put('/vehicle-maintenance/{vehicleMaintenance}', [VehicleMaintenanceController::class, 'update'])->name('vehicle-maintenance.update');
        Route::delete('/vehicle-maintenance/{vehicleMaintenance}', [VehicleMaintenanceController::class, 'destroy'])->name('vehicle-maintenance.destroy');
    });

    Route::middleware('permission:agreements')->group(function () {
        Route::get('/agreements', [AgreementController::class, 'index'])->name('agreements.index');
    });
    Route::middleware(['role:super_admin', 'permission:agreements'])->group(function () {
        Route::post('/agreements', [AgreementController::class, 'store'])->name('agreements.store');
        Route::put('/agreements/{agreement}', [AgreementController::class, 'update'])->name('agreements.update');
        Route::delete('/agreements/{agreement}', [AgreementController::class, 'destroy'])->name('agreements.destroy');
    });

    Route::middleware('permission:gps_logs')->group(function () {
        Route::get('/gps-logs', [GpsLogController::class, 'index'])->name('gps-logs.index');
        Route::get('/gps-logs/report', [GpsLogController::class, 'monthlyReport'])->name('gps-logs.report');
    });
    Route::middleware(['role:super_admin', 'permission:gps_logs'])->group(function () {
        Route::post('/gps-logs/sheet', [GpsLogController::class, 'saveSheet'])->name('gps-logs.sheet');
        Route::post('/gps-logs/service', [GpsLogController::class, 'saveService'])->name('gps-logs.service');
        Route::post('/gps-logs', [GpsLogController::class, 'store'])->name('gps-logs.store');
        Route::put('/gps-logs/{gpsLog}', [GpsLogController::class, 'update'])->name('gps-logs.update');
        Route::delete('/gps-logs/{gpsLog}', [GpsLogController::class, 'destroy'])->name('gps-logs.destroy');
    });

    Route::middleware(['role:admin', 'permission:users_manage'])->group(function () {
        Route::get('/users', [UserManagementController::class, 'index'])->name('users.index');
    });
    Route::middleware(['role:super_admin', 'permission:users_manage'])->group(function () {
        Route::post('/users', [UserManagementController::class, 'store'])->name('users.store');
        Route::put('/users/{user}', [UserManagementController::class, 'update'])->name('users.update');
        Route::delete('/users/{user}', [UserManagementController::class, 'destroy'])->name('users.destroy');
    });

    Route::middleware(['role:admin', 'permission:permissions_manage'])->group(function () {
        Route::get('/permissions', [PermissionManagementController::class, 'index'])->name('permissions.index');
    });
    Route::middleware(['role:super_admin', 'permission:permissions_manage'])->group(function () {
        Route::put('/permissions/{role}', [PermissionManagementController::class, 'update'])->name('permissions.update');
    });

    Route::middleware(['role:admin,partner', 'permission:rental_trips'])->group(function () {
        Route::get('/rental-trips', [RentalTripController::class, 'index'])->name('rental-trips.index');
        Route::get('/rental-trips/export/pdf', [RentalTripController::class, 'exportPdf'])->name('rental-trips.export-pdf');
        Route::get('/rental-trips/{booking}/invoice/pdf', [RentalTripController::class, 'invoicePdf'])->name('rental-trips.invoice-pdf');
    });

    Route::middleware('role:admin')->group(function () {
        Route::get('/support-requests', [CustomerSupportRequestController::class, 'index'])->name('support-requests.index');
        Route::get('/rent-requests', [RentRequestController::class, 'index'])->name('rent-requests.index');
        Route::get('/availability-check', [AvailabilityCheckController::class, 'index'])->name('availability-check.index');
        Route::get('/orders/create', [OrderController::class, 'create'])->name('orders.create');
        Route::get('/orders/customers/search', [OrderController::class, 'searchCustomers'])->name('orders.customers.search');
        Route::post('/orders', [OrderController::class, 'store'])->name('orders.store');
    });
    Route::middleware('role:super_admin')->group(function () {
        Route::put('/rent-requests/{rentRequest}', [RentRequestController::class, 'update'])->name('rent-requests.update');
        Route::post('/rent-requests/{rentRequest}/accept', [RentRequestController::class, 'accept'])->name('rent-requests.accept');
        Route::delete('/rent-requests/{rentRequest}', [RentRequestController::class, 'destroy'])->name('rent-requests.destroy');
        Route::post('/rental-trips/{booking}/cancel', [RentalTripController::class, 'cancel'])->name('rental-trips.cancel');
        Route::post('/rental-trips/{booking}/handover', [RentalTripController::class, 'handover'])->name('rental-trips.handover');
        Route::post('/rental-trips/{booking}/return', [RentalTripController::class, 'returnTrip'])->name('rental-trips.return');
        Route::post('/rental-trips/{booking}/payment/base/paid', [RentalTripController::class, 'markBasePaymentPaid'])->name('rental-trips.payment.base.paid');
        Route::post('/rental-trips/{booking}/payment/additional/paid', [RentalTripController::class, 'markAdditionalPaymentPaid'])->name('rental-trips.payment.additional.paid');
    });
});
