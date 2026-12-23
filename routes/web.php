<?php

use App\Http\Controllers\AdviceController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\DevLoginController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\FormConfirmationController;
use App\Http\Controllers\FormDefinitionController;
use App\Http\Controllers\FormSubmissionController;
use App\Http\Controllers\FormSubmitController;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\Groups\GroupUserController;
use App\Http\Controllers\ImageController;
use App\Http\Controllers\MailAccountController;
use App\Http\Controllers\MapEmbedController;
use App\Http\Controllers\MapPointCategoryController;
use App\Http\Controllers\MapPointCharacteristicController;
use App\Http\Controllers\MapPointConsentController;
use App\Http\Controllers\MapPointContactController;
use App\Http\Controllers\MapPointContactManageController;
use App\Http\Controllers\MapPointController;
use App\Http\Controllers\MapPointExportController;
use App\Http\Controllers\MapPointFollowUpController;
use App\Http\Controllers\MapPointImportController;
use App\Http\Controllers\MapPointManageController;
use App\Http\Controllers\MapPointSpreadsheetMappingController;
use App\Http\Controllers\MapPointStatusController;
use App\Http\Controllers\NextcloudGroupController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\SystemAdminController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\CheckSysAdmin;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::middleware('auth')->group(function (): void {
    Route::get('/dashboard', [PageController::class, 'dashboard'])->name('dashboard');
    Route::get('/initiatives/select', [PageController::class, 'initiativeSelection'])->name('initiatives.select');
    Route::get('/profile', [PageController::class, 'profile'])->name('profile');
    Route::resource('users', UserController::class)->only(['index', 'store', 'update']);
    Route::get('/settings', [PageController::class, 'settings'])->name('settings');
    Route::get('/advices', [PageController::class, 'advices'])->name('advices');
    Route::get('/advices/{advice}', [PageController::class, 'showAdvice'])->name('advices.show');

    Route::delete('advices/{advice}', [AdviceController::class, 'delete'])->name('advices.delete');

    Route::post('/advices/{advice}/comments', [AdviceController::class, 'storeComment'])->name('advices.comment.store');
    Route::get('/advicesmap', [PageController::class, 'advicesMap'])->name('advices.map');
    Route::get('/advices', [AdviceController::class, 'index'])->name('advices');
    Route::get('/advices/{advice}', [AdviceController::class, 'show'])->name('advices.show');
    Route::get('/advicesmap', [AdviceController::class, 'map'])->name('advices.map');
    Route::get('/backend', fn () => redirect()->route('dashboard'))->middleware('auth')->name('backend');

    Route::resource('groups', GroupController::class);
    Route::resource('groups.users', GroupUserController::class);

    Route::post('actAsGroup/{group}', [UserController::class, 'actAsGroup'])->name('actAsGroup');
    Route::post('actAsSystemAdmin', [UserController::class, 'actAsSystemAdmin'])->name('actAsSystemAdmin');

    Route::post('/groups/{group}/consulting-area', [GroupController::class, 'updateConsultingArea'])
        ->name('groups.consulting-area.update');

    Route::delete('/groups/{group}/consulting-area', [GroupController::class, 'deleteConsultingArea'])
        ->name('groups.consulting-area.delete');

    Route::post('/advices', [AdviceController::class, 'store'])->name('advices.store');
    Route::put('advices/{advice}', [AdviceController::class, 'update'])->name('advices.update');
    Route::put('advices/{advice}/status', [AdviceController::class, 'updateStatus'])->name('advices.updateStatus');
    Route::put('advices/{advice}/advisor', [AdviceController::class, 'updateAdvisor'])->name('advices.updateAdvisor');
    Route::put('/groups/{group}/dashboard-info', [GroupController::class, 'updateDashboardInfo'])
        ->name('groups.dashboard-info.update');

    Route::put('/groups/{group}/new-advice-mail', [GroupController::class, 'updateNewAdviceMail'])
        ->name('groups.new-advice-mail.update');

    Route::get('/groups/{group}/nextcloud', [NextcloudGroupController::class, 'index'])
        ->name('groups.nextcloud');
    Route::post('/groups/{group}/nextcloud/{ncUser}/import', [NextcloudGroupController::class, 'import'])
        ->name('groups.nextcloud.import');
    Route::post('/groups/{group}/nextcloud/{ncUser}/add-to-group', [NextcloudGroupController::class, 'addToGroup'])
        ->name('groups.nextcloud.add-to-group');

    Route::post('advices/{advice}/assign', [AdviceController::class, 'assign'])->name('advices.assign');
    Route::post('advices/{advice}/unassign', [AdviceController::class, 'unassign'])->name('advices.unassign');
    Route::post('advices/{advice}/transfer', [AdviceController::class, 'transfer'])->name('advices.transfer');

    Route::post('advices/{advice}/checklist-entries', [AdviceController::class, 'storeChecklistEntry'])->name('checklist-entries.store');
    Route::put('advices/{advice}/checklist-entries/{checklistEntry}', [AdviceController::class, 'updateChecklistEntry'])->name('checklist-entries.update');

    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');

    Route::resource('form-definitions', FormDefinitionController::class);
    Route::post('form-definitions/from-template', [FormDefinitionController::class, 'storeFromTemplate'])
        ->name('form-definitions.from-template');

    Route::resource('form-submissions', FormSubmissionController::class)->only(['index']);
    Route::post('form-submissions/{formSubmission}/mark-seen', [FormSubmissionController::class, 'markSeen'])
        ->name('form-submissions.mark-seen');
    Route::post('form-submissions/{formSubmission}/mark-unseen', [FormSubmissionController::class, 'markUnseen'])
        ->name('form-submissions.mark-unseen');
    Route::post('form-submissions/{formSubmission}/resend-confirmation', [FormSubmissionController::class, 'resendConfirmation'])
        ->name('form-submissions.resend-confirmation');
    Route::get('form-images/{formSubmission}/{image}', [ImageController::class, 'formSubmission'])->name('form-images.show');

    Route::get('mappoints-map', [MapPointController::class, 'map'])->name('map-points-map');

    // Registered before the resource, otherwise "mappoints/{mappoint}" would catch these paths.
    Route::get('mappoints/import', [MapPointImportController::class, 'create'])->name('mappoints.import.create');
    Route::post('mappoints/import/upload', [MapPointImportController::class, 'upload'])->name('mappoints.import.upload');
    Route::post('mappoints/import/preview', [MapPointImportController::class, 'preview'])->name('mappoints.import.preview');
    Route::post('mappoints/import', [MapPointImportController::class, 'store'])->name('mappoints.import.store');
    Route::post('mappoints/spreadsheet-mappings', [MapPointSpreadsheetMappingController::class, 'store'])->name('mappoints.spreadsheet-mappings.store');
    Route::put('mappoints/spreadsheet-mappings/{mapping}', [MapPointSpreadsheetMappingController::class, 'update'])->name('mappoints.spreadsheet-mappings.update');
    Route::delete('mappoints/spreadsheet-mappings/{mapping}', [MapPointSpreadsheetMappingController::class, 'destroy'])->name('mappoints.spreadsheet-mappings.destroy');
    Route::get('mappoints/export', MapPointExportController::class)->name('mappoints.export');
    Route::delete('mappoints', [MapPointController::class, 'destroyMany'])->name('mappoints.destroy-many');
    Route::patch('mappoints/category', [MapPointController::class, 'updateCategoryOfMany'])->name('mappoints.update-category-of-many');
    Route::patch('mappoints/characteristic', [MapPointController::class, 'updateCharacteristicOfMany'])->name('mappoints.update-characteristic-of-many');
    Route::patch('mappoints/status', [MapPointController::class, 'updateStatusOfMany'])->name('mappoints.update-status-of-many');
    Route::patch('mappoints/published', [MapPointController::class, 'updatePublishedOfMany'])->name('mappoints.update-published-of-many');
    Route::post('mappoints/{mappoint}/refuse-consent', [MapPointConsentController::class, 'refuse'])->name('mappoints.refuse-consent');
    Route::post('mappoints/{mappoint}/send-edit-link', [MapPointConsentController::class, 'sendEditLink'])->name('mappoints.send-edit-link');

    Route::resource('mappoints', MapPointController::class);
    Route::post('mappoint-categories/{mappoint_category}/fields', [MapPointCategoryController::class, 'editFields'])->name('mappoint-categories.fields.edit');
    Route::post('mappoint-categories/{mappoint_category}/characteristics', [MapPointCharacteristicController::class, 'store'])->name('mappoint-categories.characteristics.store');
    Route::put('mappoint-categories/{mappoint_category}/characteristics/order', [MapPointCharacteristicController::class, 'reorder'])->name('mappoint-categories.characteristics.reorder');
    Route::put('mappoint-characteristics/{map_point_characteristic}', [MapPointCharacteristicController::class, 'update'])->name('mappoint-characteristics.update');
    Route::delete('mappoint-characteristics/{map_point_characteristic}', [MapPointCharacteristicController::class, 'destroy'])->name('mappoint-characteristics.destroy');
    Route::post('mappoint-characteristics/{map_point_characteristic}/fields', [MapPointCharacteristicController::class, 'editFields'])->name('mappoint-characteristics.fields.edit');
    Route::post('mappoint-categories/{mappoint_category}/statuses', [MapPointStatusController::class, 'store'])->name('mappoint-categories.statuses.store');
    Route::put('mappoint-categories/{mappoint_category}/statuses/order', [MapPointStatusController::class, 'reorder'])->name('mappoint-categories.statuses.reorder');
    Route::put('mappoint-categories/{mappoint_category}/default-status', [MapPointStatusController::class, 'updateDefault'])->name('mappoint-categories.default-status.update');
    Route::put('mappoint-statuses/{map_point_status}', [MapPointStatusController::class, 'update'])->name('mappoint-statuses.update');
    Route::delete('mappoint-statuses/{map_point_status}', [MapPointStatusController::class, 'destroy'])->name('mappoint-statuses.destroy');
    Route::resource('mappoint-categories', MapPointCategoryController::class);
    Route::resource('map-embeds', MapEmbedController::class);

    // Mail account page (no enc_key required – user can always view setup)
    Route::get('/mail/account', [MailAccountController::class, 'show'])->name('mail.account.show');
    // Mail routes that do not require the encryption key
    Route::post('/mail/discover', [MailAccountController::class, 'discover'])->name('mail.discover');

    // Mail operations that require the encryption key cookie
    Route::middleware('enc_key')->group(function (): void {
        Route::post('/mail/account', [MailAccountController::class, 'store'])->name('mail.account.store');
        Route::delete('/mail/account', [MailAccountController::class, 'destroy'])->name('mail.account.destroy');
    });

    // System Admin Routes
    Route::middleware(CheckSysAdmin::class)->group(function (): void {
        Route::get('/system-admin', [SystemAdminController::class, 'index'])->name('system-admin');
        Route::post('/system-admin/migrate', [SystemAdminController::class, 'migrate'])->name('system-admin.migrate');
        Route::post('/system-admin/seed', [SystemAdminController::class, 'seed'])->name('system-admin.seed');
        Route::post('/system-admin/geocode-pending', [SystemAdminController::class, 'geocodePending'])->name('system-admin.geocode-pending');
        Route::post('/system-admin/backups', [SystemAdminController::class, 'createBackup'])->name('system-admin.backups.create');
        Route::get('/system-admin/backups/{backup}', [SystemAdminController::class, 'downloadBackup'])->name('system-admin.backups.download');
        Route::delete('/system-admin/backups/{backup}', [SystemAdminController::class, 'deleteBackup'])->name('system-admin.backups.destroy');
    });
});

Route::get('/change-password', [PageController::class, 'changePassword'])->name('password.reset');
Route::post('/change-password', [NewPasswordController::class, 'store'])->name('change-password.store');

Route::get('/', fn () => redirect()->route('dashboard'))->name('home');

Route::get('/login-form', [PageController::class, 'login'])->name('login');
Route::post('/login-form', [AuthenticatedSessionController::class, 'store'])->name('login.store');
Route::get('/register', [RegisterController::class, 'show'])->name('register');
Route::post('/register', [RegisterController::class, 'store'])->name('register.store');
Route::get('/reset-password', [PageController::class, 'resetPassword'])->name('reset-password');
Route::post('/reset-password', [PasswordResetLinkController::class, 'store'])->name('forgot-password');
Route::get('newadvice', [PageController::class, 'newAdvice'])->name('newadvice');
Route::get('impress', [PageController::class, 'impress'])->name('impress');
Route::get('datapolicy', [PageController::class, 'datapolicy'])->name('datapolicy');

if (app()->environment('local')) {
    Route::get('/dev-login/{user}', [DevLoginController::class, 'login'])->name('dev.login');
}

Route::get('/forms/confirm/{token}', [FormConfirmationController::class, 'show'])
    ->name('form.confirm.show');
Route::post('/forms/confirm/{token}', [FormConfirmationController::class, 'confirm'])
    ->name('form.confirm')
    ->middleware('throttle:form-submit');

Route::get('/forms/{formDefinition}', [FormSubmitController::class, 'show'])
    ->name('form.show');
Route::post('/forms/{formDefinition}', [FormSubmitController::class, 'submit'])
    ->name('form.submit')
    ->withoutMiddleware(PreventRequestForgery::class)
    ->middleware([HandlePrecognitiveRequests::class, 'throttle:form-submit']);

Route::get('/map/{mapEmbed}', [MapPointController::class, 'publicMap'])
    ->name('map.public');

// The person behind a map point manages it with a link sent to its contact address.
Route::get('/eintrag', [MapPointManageController::class, 'request'])->name('map-point.manage.request');
Route::post('/eintrag', [MapPointManageController::class, 'sendForAddress'])
    ->name('map-point.manage.send-for-address')
    ->middleware('throttle:form-submit');
Route::get('/eintrag/{mapPoint}/link', [MapPointManageController::class, 'requestForPoint'])->name('map-point.manage.request-for-point');
Route::post('/eintrag/{mapPoint}/link', [MapPointManageController::class, 'sendForPoint'])
    ->name('map-point.manage.send-for-point')
    ->middleware('throttle:form-submit');
Route::get('/eintrag/verwalten/{token}', [MapPointManageController::class, 'show'])->name('map-point.manage.show');
Route::get('/eintrag/verwalten/{token}/ergaenzen', [MapPointFollowUpController::class, 'show'])->name('map-point.manage.follow-up');
Route::post('/eintrag/verwalten/{token}/ergaenzen', [MapPointFollowUpController::class, 'submit'])
    ->name('map-point.manage.follow-up.submit')
    ->middleware([HandlePrecognitiveRequests::class, 'throttle:form-submit']);
Route::get('/eintrag/verwalten/{token}/bilder/{image}', [MapPointFollowUpController::class, 'image'])
    ->name('map-point.manage.image')
    ->middleware('throttle:map-point-images');
Route::middleware('throttle:form-submit')->group(function (): void {
    Route::put('/eintrag/verwalten/{token}/einwilligung', [MapPointManageController::class, 'updateConsent'])->name('map-point.manage.consent');
    Route::post('/eintrag/verwalten/{token}/widerrufen', [MapPointManageController::class, 'revoke'])->name('map-point.manage.revoke');
    Route::put('/eintrag/verwalten/{token}/status', [MapPointManageController::class, 'updateStatus'])->name('map-point.manage.status');
    Route::put('/eintrag/verwalten/{token}/kontakt', [MapPointManageController::class, 'updateContact'])->name('map-point.manage.contact');
    Route::delete('/eintrag/verwalten/{token}', [MapPointManageController::class, 'destroy'])->name('map-point.manage.destroy');
});

// Public images are served to anyone, so the route is outside of the auth group. Access is checked per image.
Route::get('/map-point-images/{mapPoint}/{image}', [ImageController::class, 'mapPoint'])
    ->name('map-point-images.show')
    ->middleware('throttle:map-point-images');
Route::get('/map/{mapEmbed}/points/{mapPoint}/contact', [MapPointContactController::class, 'create'])
    ->name('map-contact.create')
    ->middleware('throttle:map-contact');
Route::post('/map/{mapEmbed}/points/{mapPoint}/contact', [MapPointContactController::class, 'store'])
    ->name('map-contact.store')
    ->withoutMiddleware(PreventRequestForgery::class)
    ->middleware([HandlePrecognitiveRequests::class, 'throttle:map-contact']);

Route::prefix('map-contact')->name('map-contact.')->middleware('throttle:map-contact')->group(function (): void {
    Route::get('/confirm/{token}', [MapPointContactController::class, 'showConfirmation'])->name('confirm.show');
    Route::post('/confirm/{token}', [MapPointContactController::class, 'confirm'])->name('confirm');

    Route::get('/verify/{token}', [MapPointContactManageController::class, 'showVerification'])->name('verify.show');
    Route::post('/verify/{token}', [MapPointContactManageController::class, 'verify'])->name('verify');

    // Links of older mails, the manage page of the point took over.
    Route::get('/points/{mapPoint}/unsubscribe', [MapPointContactManageController::class, 'unsubscribe'])->name('unsubscribe');
    Route::get('/manage/{token}', [MapPointContactManageController::class, 'manage'])->name('manage.show');
});

Route::put('/users/{user}/password', [UserController::class, 'changePassword'])
    ->name('users.changePassword');
