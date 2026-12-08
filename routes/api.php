<?php

use Maatwebsite\Excel\Row;
use App\Models\Information;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BillController;
use App\Http\Controllers\Api\V1\HomeController;
use App\Http\Controllers\Api\V1\SaldoController;
use App\Http\Controllers\Api\V1\SavingController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\TahfidzController;
use App\Http\Controllers\Api\V1\ScheduleController;
use App\Http\Controllers\Api\V1\StudyGradeController;
use App\Http\Controllers\Api\V1\InformationController;
use App\Http\Controllers\Api\V1\TransactionController;
use App\Http\Controllers\Api\V1\ForgotPasswordController;
use App\Http\Controllers\Api\V1\ApplicationMenuController;
use App\Http\Controllers\Api\V1\StudentAchievementController;
use App\Http\Controllers\Api\V1\StudentCounselingScoreController;


// Public Mobile App Updater & Version Check
Route::get('mobile/version-check', [\App\Http\Controllers\Api\MobileAppController::class, 'versionCheck'])->name('api.mobile.version-check');

// PSB Standalone -> Master App Sync Receiver (validates X-API-KEY with HTTP 401)
Route::post('v1/psb/registrations/sync', [\App\Http\Controllers\Api\V1\PsbSyncReceiverController::class, 'sync'])
    ->middleware('throttle:60,1')
    ->name('api.v1.psb.registrations.sync');

Route::group(['prefix' => 'v1', 'middleware' => 'validate_api_key'], function () {
    // Route::get('/help', [HelpController::class, 'index']); //help

    Route::group(['prefix' => 'auth'], function () {
        Route::post('login', [AuthController::class, 'phoneLogin']);
        Route::post('logout', [AuthController::class, 'logout']);
    });


    Route::group(['middleware' => 'auth:api'], function () {
        Route::post('update-fcm-token', [AuthController::class, 'updateFcm']);
        Route::get('home', [HomeController::class, 'index']);
        Route::get('information', [HomeController::class, 'information']);
        Route::get('list-student', [HomeController::class, 'listStudent']);

        // unit transfer
        Route::post('unit-transfer/continue', [\App\Http\Controllers\Api\V1\UnitTransferController::class, 'continueUnit']);

        // start api bill
        Route::group(['prefix' => 'bill'], function () {
            Route::get('/', [BillController::class, 'index']);
            Route::get('/history', [BillController::class, 'history']);
            Route::get('/{id}', [BillController::class, 'show']);
        });

        // start api transaction
        Route::group(['prefix' => 'transaction'], function () {
            Route::get('payment-method', [TransactionController::class, 'listPaymentMethod']);
            Route::post('/pay', [TransactionController::class, 'pay']);
            Route::post('/upload-proof', [TransactionController::class, 'uploadProof']);
            Route::get('/proof/{id}', [TransactionController::class, 'proof']);
            Route::post('/reupload-proof/{id}', [TransactionController::class, 'reuploadProof']);
            Route::get('/{id}', [TransactionController::class, 'show']);
        });

        // start saldo
        Route::group(['prefix' => 'saldo'], function () {
            Route::get('/', [SaldoController::class, 'index']);
            Route::get('/{id}', [SaldoController::class, 'show']);
            Route::post('/block', [SaldoController::class, 'block']);
            Route::post('/topup', [SaldoController::class, 'topup']);
            Route::post('/sett-limit', [SaldoController::class, 'settLimit']);
        });

        // start saving
        Route::group(['prefix' => 'saving'], function () {
            Route::get('/', [SavingController::class, 'index']);
            Route::post('/topup', [SavingController::class, 'topup']);
            Route::get('/{id}', [SavingController::class, 'show']);
        });

        // start tahfidz
        Route::group(['prefix' => 'tahfidz'], function () {
            Route::get('/', [TahfidzController::class, 'index']);
            Route::get('/{id}', [TahfidzController::class, 'show']);
        });
        // start student achievement
        Route::group(['prefix' => 'student-achievement'], function () {
            Route::get('/', [StudentAchievementController::class, 'index']);
        });

        // start student counseling score
        Route::group(['prefix' => 'student-counseling-score'], function () {
            Route::get('/', [StudentCounselingScoreController::class, 'index']);
        });

        // start schedule
        Route::group(['prefix' => 'schedule'], function () {
            Route::get('/', [ScheduleController::class, 'index']);
        });

        // start study-grade
        Route::group(['prefix' => 'study-grade'], function () {
            Route::get('/', [StudyGradeController::class, 'index']);
            Route::get('/list-classroom', [StudyGradeController::class, 'listClassroom']);
            Route::get('list-semester', [StudyGradeController::class, 'listSemester']);
        });

        // start profile
        Route::group(['prefix' => 'profile'], function () {
            Route::get('/', [ProfileController::class, 'index']);
            Route::post('update-avatar', [ProfileController::class, 'updateAvatar']);
            Route::post('update-profile', [ProfileController::class, 'updateProfile']);
            Route::post('change-password', [ProfileController::class, 'changePassword']);
        });
    });
    Route::get('app-information', [InformationController::class, 'index']);
    Route::group(['prefix' => 'information'], function () {
        Route::get('/help', [InformationController::class, 'help']);
        Route::get('app-setting', [InformationController::class, 'appSetting']);
    });

    // start application menu
    Route::group(['prefix' => 'application-menu'], function () {
        Route::get('/', [ApplicationMenuController::class, 'index']);
    });

    // start forgot password
    Route::group(
        ['prefix' => 'forgot-password'],
        function () {
            Route::get('request-token', [ForgotPasswordController::class, 'requestToken']);
            Route::post('match-token', [ForgotPasswordController::class, 'matchToken']);
            Route::post('reset-password', [ForgotPasswordController::class, 'resetPassword']);
        }
    );
});



Route::prefix('ct-mobile')->middleware(['web'])->group(function () {
    Route::post('login', [App\Http\Controllers\Api\Wali\AuthController::class, 'login']);
    Route::post('logout', [App\Http\Controllers\Api\Wali\AuthController::class, 'logout']);
    Route::get('app-settings', [App\Http\Controllers\Api\Wali\AuthController::class, 'settings']);

    Route::middleware(['auth:wali'])->group(function () {
    Route::get('dashboard', [App\Http\Controllers\Api\Wali\DashboardController::class, 'index']);
    Route::get('informations', [App\Http\Controllers\Api\Wali\InformationController::class, 'index']);
    Route::get('informations/{id}', [App\Http\Controllers\Api\Wali\InformationController::class, 'show']);
    Route::get('students', [App\Http\Controllers\Api\Wali\StudentController::class, 'index']);
    Route::get('active-student', [App\Http\Controllers\Api\Wali\StudentController::class, 'active']);
    Route::get('saldo-histories', [App\Http\Controllers\Api\Wali\SaldoHistoryController::class, 'index']);
    Route::get('saving-histories', [App\Http\Controllers\Api\Wali\SavingHistoryController::class, 'index']);
    Route::get('bills', [App\Http\Controllers\Api\Wali\BillController::class, 'index']);
    Route::get('bills/{id}', [App\Http\Controllers\Api\Wali\BillController::class, 'show']);
    Route::get('pos-transactions', [App\Http\Controllers\Api\Wali\PosTransactionController::class, 'index']);
    Route::get('bill-transactions', [App\Http\Controllers\Api\Wali\BillTransactionController::class, 'index']);
    Route::post('topup', [App\Http\Controllers\Api\Wali\TopupController::class, 'store'])->middleware('throttle:transactions');
    Route::post('checkout', [App\Http\Controllers\Api\Wali\CheckoutController::class, 'store'])->middleware('throttle:transactions');
    Route::get('payment/{id}', [App\Http\Controllers\Api\Wali\PaymentController::class, 'show']);
    Route::post('payment/{id}/upload-proof', [App\Http\Controllers\Api\Wali\PaymentProofController::class, 'store'])->middleware('throttle:transactions');
    Route::post('payment/{id}/cancel-proof', [App\Http\Controllers\Api\Wali\PaymentProofController::class, 'cancel']);
    Route::post('payment/{id}/cancel-transaction', [App\Http\Controllers\Api\Wali\PaymentController::class, 'cancelTransaction']);
    Route::get('limit', [App\Http\Controllers\Api\Wali\LimitController::class, 'show']);
    Route::put('limit', [App\Http\Controllers\Api\Wali\LimitController::class, 'update']);
    Route::get('payment-methods', [App\Http\Controllers\Api\Wali\PaymentMethodController::class, 'index']);
    Route::get('profile', [App\Http\Controllers\Api\Wali\ProfileController::class, 'show']);
    Route::put('profile', [App\Http\Controllers\Api\Wali\ProfileController::class, 'update']);
    Route::post('update-fcm-token', [App\Http\Controllers\Api\Wali\ProfileController::class, 'updateFcmToken']);
    Route::post('switch-role', [App\Http\Controllers\Api\Wali\ProfileController::class, 'switchRole']);
    Route::put('password', [App\Http\Controllers\Api\Wali\PasswordController::class, 'update']);

    // Blokir Saldo
    Route::get('block-status', [App\Http\Controllers\Api\Wali\BlockController::class, 'show']);
    Route::post('block-toggle', [App\Http\Controllers\Api\Wali\BlockController::class, 'toggle']);

    // Tahfidz
    Route::get('tahfidz', [App\Http\Controllers\Api\Wali\TahfidzController::class, 'index']);
    Route::get('attendances', [App\Http\Controllers\Api\Wali\WaliAttendanceController::class, 'index']);

    // Perilaku (Counseling)
    Route::get('counseling', [App\Http\Controllers\Api\Wali\CounselingController::class, 'index']);

    // Prestasi
    Route::get('achievements', [App\Http\Controllers\Api\Wali\AchievementController::class, 'index']);

    // Nilai (Study Grades)
    Route::get('study-grades', [App\Http\Controllers\Api\Wali\StudyGradeController::class, 'index']);
    Route::get('semesters', [App\Http\Controllers\Api\Wali\StudyGradeController::class, 'semesters']);

    // Petugas (Staff Directory)
    Route::get('officers', [App\Http\Controllers\Api\Wali\OfficerController::class, 'index']);

    // Mutasi Pindah Unit
    Route::post('unit-transfer/continue', [App\Http\Controllers\Api\Wali\UnitTransferController::class, 'continueUnit']);

    // Perizinan Santri (Leave Permits) - Wali Santri Pemohon
    Route::get('permits', [App\Http\Controllers\Api\Wali\WaliPermitController::class, 'index']);
    Route::post('permits', [App\Http\Controllers\Api\Wali\WaliPermitController::class, 'store']);
    Route::get('permits/{id}', [App\Http\Controllers\Api\Wali\WaliPermitController::class, 'show']);
    Route::post('permits/{id}/report-return', [App\Http\Controllers\Api\Wali\WaliPermitController::class, 'reportReturn']);
    });

    // Perizinan Santri (Leave Permits) - Penanggung Jawab / Staff Asrama
    Route::middleware(['auth:web'])->group(function () {
        Route::post('penanggung-jawab/update-fcm-token', [App\Http\Controllers\Api\Wali\PenanggungJawabPermitController::class, 'updateFcmToken']);
        Route::get('penanggung-jawab/permits/pending', [App\Http\Controllers\Api\Wali\PenanggungJawabPermitController::class, 'pendingList']);
        Route::post('penanggung-jawab/permits/{id}/action', [App\Http\Controllers\Api\Wali\PenanggungJawabPermitController::class, 'action']);
        Route::get('penanggung-jawab/permits/active', [App\Http\Controllers\Api\Wali\PenanggungJawabPermitController::class, 'activeList']);
        Route::get('penanggung-jawab/permits/overdue', [App\Http\Controllers\Api\Wali\PenanggungJawabPermitController::class, 'overdueList']);
        Route::get('penanggung-jawab/permits/pending-return', [App\Http\Controllers\Api\Wali\PenanggungJawabPermitController::class, 'pendingReturnList']);
        Route::post('penanggung-jawab/permits/{id}/action-return', [App\Http\Controllers\Api\Wali\PenanggungJawabPermitController::class, 'actionReturn']);
        Route::post('penanggung-jawab/permits/scan', [App\Http\Controllers\Api\Wali\PenanggungJawabPermitController::class, 'scanBarcode']);
        Route::get('penanggung-jawab/dashboard-stats', [App\Http\Controllers\Api\Wali\PenanggungJawabPermitController::class, 'dashboardStats']);
        Route::get('penanggung-jawab/my-students', [App\Http\Controllers\Api\Wali\PenanggungJawabPermitController::class, 'myStudents']);
        Route::get('penanggung-jawab/my-students/{studentId}/history', [App\Http\Controllers\Api\Wali\PenanggungJawabPermitController::class, 'studentHistory']);
    });

    // Biometric & Mobile Attendance Routes
    Route::post('biometric/log', [App\Http\Controllers\Api\BiometricAttendanceController::class, 'logWebhook']);
    Route::post('attendance/mobile-checkin', [App\Http\Controllers\Api\BiometricAttendanceController::class, 'mobileCheckin']);
});

// Internal Migration Endpoint from Old App
Route::prefix('internal/migration')->group(function () {
    Route::post('receive-saldo', [\App\Http\Controllers\Api\MigrationReceiverController::class, 'receiveSaldo']);
    Route::match(['get', 'post'], 'export-current-saldo', [\App\Http\Controllers\Api\MigrationReceiverController::class, 'exportCurrentSaldo']);
});

