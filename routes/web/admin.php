<?php

use App\Enums\LegalPage;
use App\Http\Controllers\Admin\AccommodationsController as AdminAccommodationsController;
use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\AuthenticationController;
use App\Http\Controllers\Admin\BookingsController;
use App\Http\Controllers\Admin\CampVacationBookingsController;
use App\Http\Controllers\Admin\GuestBookingLinksController;
use App\Http\Controllers\Admin\CampsController;
use App\Http\Controllers\Admin\Category\AdminCategoryCityController;
use App\Http\Controllers\Admin\Category\AdminCategoryCountryController;
use App\Http\Controllers\Admin\Category\AdminCategoryDestinationHubController;
use App\Http\Controllers\Admin\Category\AdminCategoryHubController;
use App\Http\Controllers\Admin\Category\AdminCategoryMethodsController;
use App\Http\Controllers\Admin\Category\AdminCategoryRegionController;
use App\Http\Controllers\Admin\Category\AdminCategoryTargetFishController;
use App\Http\Controllers\Admin\ConsolidatedListingsController;
use App\Http\Controllers\Admin\ContactRequestsController;
use App\Http\Controllers\Admin\CustomersController;
use App\Http\Controllers\Admin\EmailLogsController;
use App\Http\Controllers\Admin\EmployeesController;
use App\Http\Controllers\Admin\FAQController as AdminFaqController;
use App\Http\Controllers\Admin\FinanceController;
use App\Http\Controllers\Admin\FinancialDashboardController;
use App\Http\Controllers\Admin\GuideAnalyticsController;
use App\Http\Controllers\Admin\GuideRequestReviewController;
use App\Http\Controllers\Admin\GuidesController;
use App\Http\Controllers\Admin\GuidingsController as AdminGuidingsController;
use App\Http\Controllers\Admin\GuidingsSettingController;
use App\Http\Controllers\Admin\ListingAttributeController;
use App\Http\Controllers\Admin\MonthlyHighlightController;
use App\Http\Controllers\Admin\NewsletterSubscribersController;
use App\Http\Controllers\Admin\OfferSendoutController;
use App\Http\Controllers\Admin\PageAttributeController;
use App\Http\Controllers\Admin\Crm\CaseActionsController;
use App\Http\Controllers\Admin\Crm\CaseProductController;
use App\Http\Controllers\Admin\Crm\CasesController;
use App\Http\Controllers\Admin\Crm\TodayController;
use App\Http\Controllers\Admin\PaymentsController as AdminPaymentsController;
use App\Http\Controllers\Admin\ProductReportsController;
use App\Http\Controllers\Admin\ReviewsController;
use App\Http\Controllers\Admin\SalesDocumentsController;
use App\Http\Controllers\Admin\SalesTextsController;
use App\Http\Controllers\Admin\ScheduledTasksController;
use App\Http\Controllers\Admin\SecurityThreatsController;
use App\Http\Controllers\Admin\SpecialOffersController;
use App\Http\Controllers\Admin\StrategyController;
use App\Http\Controllers\Admin\SupportTicketsController;
use App\Http\Controllers\Admin\AdminTermsSectionController;
use App\Http\Controllers\Admin\TranslationController;
use App\Http\Controllers\Admin\TripBookingsController;
use App\Http\Controllers\Admin\VacationReviewsController;
use App\Http\Controllers\Admin\TripsController as AdminTripsController;
use App\Http\Controllers\Admin\VacationsController as AdminVacationsController;
use App\Http\Controllers\Admin\VacationTestimonialsController;
use App\Http\Controllers\Admin\VoucherOrdersController;
use App\Http\Controllers\Admin\Blog\CategoriesController as AdminCategoriesController;
use App\Http\Controllers\Admin\Blog\ThreadsController as AdminThreadsController;
use App\Http\Controllers\Admin\NewBlog\GuideThreadsController as AdminGuideThreadsController;
use App\Http\Controllers\Admin\RentalBoatsController as AdminRentalBoatsController;
use App\Http\Controllers\Auth\LoginAuthController;
use App\Http\Controllers\Admin\GuideCertificatesController;
use App\Http\Controllers\Admin\GuideBillingVerificationsController;
use App\Http\Controllers\GuideRequestsController;
use App\Http\Controllers\VacationsController;
use App\Http\Middleware\EnsureCrmEnabled;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->name('admin.')->group(function () {
    Route::name('auth.')->group(function () {
        Route::get('logins', [AuthenticationController::class, 'index'])->name('logins');
        Route::post('login', [AuthenticationController::class, 'login'])
            ->middleware('throttle:login')
            ->name('login');
        Route::post('logout', [LoginAuthController::class, 'logout'])->name('logout');
    });

    Route::middleware('auth:employees')->group(function () {
        Route::get('/', [AdminController::class, 'index'])->name('index');

        Route::get('customers/search', [CustomersController::class, 'search'])->name('customers.search');
        Route::resource('customers', CustomersController::class);
        Route::get('customersdelete/{id}', [CustomersController::class, 'customersdelete'])->name('customersdelete');
        Route::resource('guides', GuidesController::class);
        Route::get('guides/change-status/{guide}', [GuidesController::class, 'changeGuideStatus'])->name('guides.change-status');
        Route::get('guide-analytics', [GuideAnalyticsController::class, 'index'])->name('guide-analytics.index');
        Route::get('security/threats', [SecurityThreatsController::class, 'index'])->name('security.threats');

        Route::prefix('page-attribute')->name('page-attribute.')->group(function () {
            Route::get('/en', [PageAttributeController::class, 'index'])->name('en');
            Route::get('/de', [PageAttributeController::class, 'indexDe'])->name('de');
            Route::post('/submit', [PageAttributeController::class, 'store'])->name('store');
            Route::post('/update/{attribute}', [PageAttributeController::class, 'update'])->name('update');
            Route::get('/destroy/{attribute}', [PageAttributeController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('faq')->name('faq.')->group(function () {
            Route::get('/home', [AdminFaqController::class, 'home'])->name('home');
            Route::get('/vacations', [AdminFaqController::class, 'vacations'])->name('vacations');
            Route::get('/vacation-trips', [AdminFaqController::class, 'vacationTrips'])->name('vacation-trips');
            Route::get('/vacation-camps', [AdminFaqController::class, 'vacationCamps'])->name('vacation-camps');
            Route::get('/offers', [AdminFaqController::class, 'offers'])->name('offers');
            Route::get('/gift-voucher', [AdminFaqController::class, 'giftVoucher'])->name('gift-voucher');
            Route::get('/create/{page}', [AdminFaqController::class, 'create'])->name('create');
            Route::get('/edit/{faq}/{page}', [AdminFaqController::class, 'edit'])->name('edit');
            Route::post('/store', [AdminFaqController::class, 'store'])->name('store');
            Route::post('/update/{faq}', [AdminFaqController::class, 'update'])->name('update');
            Route::get('/destroy/{faq}', [AdminFaqController::class, 'destroy'])->name('destroy');
        });

        // Terms & Conditions submenu: one sections table per legal page (terms | privacy | imprint).
        Route::prefix('terms')->name('terms.')->group(function () {
            Route::post('/', [AdminTermsSectionController::class, 'store'])->name('store');
            Route::post('/reorder', [AdminTermsSectionController::class, 'reorder'])->name('reorder');
            Route::get('/{termsSection}/edit', [AdminTermsSectionController::class, 'edit'])->name('edit');
            Route::put('/{termsSection}', [AdminTermsSectionController::class, 'update'])->name('update');
            Route::delete('/{termsSection}', [AdminTermsSectionController::class, 'destroy'])->name('destroy');
            Route::get('/{termsSection}/translation', [AdminTermsSectionController::class, 'getTranslation'])->name('translation');
            Route::get('/{legalPage?}', [AdminTermsSectionController::class, 'index'])
                ->whereIn('legalPage', LegalPage::values())
                ->name('index');
            Route::get('/{legalPage}/create', [AdminTermsSectionController::class, 'create'])
                ->whereIn('legalPage', LegalPage::values())
                ->name('create');
        });

        Route::resource('monthly-highlights', MonthlyHighlightController::class)->except(['show']);
        Route::resource('vacation-testimonials', VacationTestimonialsController::class)->except(['show']);

        Route::get('guidings/search', [AdminGuidingsController::class, 'searchForSelect'])->name('guidings.search');
        Route::get('guidings/{guiding}/details', [AdminGuidingsController::class, 'details'])->name('guidings.details');
        Route::post('guidings/{guiding}/details-field', [AdminGuidingsController::class, 'updateDetailsField'])->name('guidings.details-field');
        Route::post('guidings/{guiding}/translate', [AdminGuidingsController::class, 'translate'])
            ->middleware('throttle:gemini-translation')
            ->name('guidings.translate');
        Route::post('guidings/{guiding}/language', [AdminGuidingsController::class, 'updateLanguage'])->name('guidings.update-language');
        Route::post('guidings/{guiding}/restore-images', [AdminGuidingsController::class, 'restoreImages'])->name('guidings.restore-images');
        Route::resource('guidings', AdminGuidingsController::class);
        Route::get('guidings/changeguidingstatus/{id}', [AdminGuidingsController::class, 'changeguidingstatus'])->name('changeGuidingStatus');

        Route::resource('rental-boats', AdminRentalBoatsController::class);
        Route::get('rental-boats/change-status/{id}', [AdminRentalBoatsController::class, 'changeStatus'])->name('rental-boats.change-status');

        Route::resource('accommodations', AdminAccommodationsController::class);
        Route::get('accommodations/change-status/{id}', [AdminAccommodationsController::class, 'changeStatus'])->name('accommodations.change-status');

        Route::prefix('listings')->name('listings.')->group(function () {
            Route::get('consolidated', [ConsolidatedListingsController::class, 'index'])->name('consolidated.index');
            Route::get('consolidated/export', [ConsolidatedListingsController::class, 'export'])->name('consolidated.export');
        });

        Route::resource('camps', CampsController::class);
        Route::get('camps/change-status/{id}', [CampsController::class, 'changeStatus'])->name('camps.change-status');

        Route::resource('trips', AdminTripsController::class);
        Route::get('trips/change-status/{id}', [AdminTripsController::class, 'changeStatus'])->name('trips.change-status');

        Route::resource('special-offers', SpecialOffersController::class);
        Route::get('special-offers/change-status/{id}', [SpecialOffersController::class, 'changeStatus'])->name('special-offers.change-status');

        Route::get('/bookings/guidings-search', [BookingsController::class, 'searchGuidings'])->name('bookings.guidings-search');
        Route::get('/bookings/{booking}/reschedule-data', [BookingsController::class, 'rescheduleData'])->name('bookings.reschedule-data');
        Route::post('/bookings/{booking}/reschedule', [BookingsController::class, 'rescheduleInPlace'])->name('bookings.reschedule');
        Route::resource('bookings', BookingsController::class);
        Route::post('/bookings/{booking}/save', [BookingsController::class, 'update'])->name('bookings.save');
        Route::get('/bookings/{booking}/status-history', [BookingsController::class, 'statusHistory'])->name('bookings.status-history');
        Route::get('/bookings/{booking}/email-preview', [BookingsController::class, 'emailPreview'])->name('bookings.email-preview');
        Route::get('/bookings/{booking}/guide-invoice-preview', [BookingsController::class, 'guideInvoicePreview'])->name('bookings.guide-invoice-preview');
        Route::post('/bookings/{booking}/send-booking-request-emails', [BookingsController::class, 'sendBookingRequestEmails'])->name('bookings.send-booking-request-emails');
        Route::post('/bookings/{booking}/send-guide-invoice', [BookingsController::class, 'sendGuideInvoice'])->name('bookings.send-guide-invoice');
        Route::post('/bookings/{booking}/update-guide-billing-status', [BookingsController::class, 'updateGuideBillingStatus'])->name('bookings.update-guide-billing-status');

        Route::get('trip-bookings/trips-search', [TripBookingsController::class, 'searchTrips'])->name('trip-bookings.trips-search');
        Route::post('trip-bookings', [TripBookingsController::class, 'storeManual'])->name('trip-bookings.store');

        Route::get('camp-vacation-bookings/sources-search', [CampVacationBookingsController::class, 'searchSources'])->name('camp-vacation-bookings.sources-search');
        Route::post('camp-vacation-bookings', [CampVacationBookingsController::class, 'storeManual'])->name('camp-vacation-bookings.store');

        Route::get('camp-vacation-bookings', [CampVacationBookingsController::class, 'index'])->name('camp-vacation-bookings.index');
        Route::get('camp-vacation-bookings/{campVacationBooking}/comment', [CampVacationBookingsController::class, 'showComment'])->name('camp-vacation-bookings.comment.show');
        Route::post('camp-vacation-bookings/{campVacationBooking}/comment', [CampVacationBookingsController::class, 'updateComment'])->name('camp-vacation-bookings.comment.update');
        Route::patch('camp-vacation-bookings/{campVacationBooking}/status', [CampVacationBookingsController::class, 'updateStatus'])->name('camp-vacation-bookings.update-status');
        Route::post('camp-vacation-bookings/reply', [CampVacationBookingsController::class, 'sendReply'])->name('camp-vacation-bookings.reply');
        Route::get('camp-vacation-bookings/{campVacationBooking}/status-history', [CampVacationBookingsController::class, 'statusHistory'])->name('camp-vacation-bookings.status-history');
        Route::get('camp-vacation-bookings/{campVacationBooking}/email-history', [CampVacationBookingsController::class, 'emailHistory'])->name('camp-vacation-bookings.email-history');
        Route::post('camp-vacation-bookings/{campVacationBooking}/review-request', [CampVacationBookingsController::class, 'sendReviewRequest'])->name('camp-vacation-bookings.review-request');

        Route::get('trip-bookings', [TripBookingsController::class, 'index'])->name('trip-bookings.index');
        Route::get('trip-bookings/{tripBooking}/comment', [TripBookingsController::class, 'showComment'])->name('trip-bookings.comment.show');
        Route::post('trip-bookings/{tripBooking}/comment', [TripBookingsController::class, 'updateComment'])->name('trip-bookings.comment.update');
        Route::match(['patch', 'post'], 'trip-bookings/{tripBooking}/status', [TripBookingsController::class, 'updateStatus'])->name('trip-bookings.update-status');
        Route::post('trip-bookings/reply', [TripBookingsController::class, 'sendReply'])->name('trip-bookings.reply');
        Route::get('trip-bookings/{tripBooking}/status-history', [TripBookingsController::class, 'statusHistory'])->name('trip-bookings.status-history');
        Route::get('trip-bookings/{tripBooking}/email-history', [TripBookingsController::class, 'emailHistory'])->name('trip-bookings.email-history');
        Route::post('trip-bookings/{tripBooking}/review-request', [TripBookingsController::class, 'sendReviewRequest'])->name('trip-bookings.review-request');
        Route::get('voucher-orders', [VoucherOrdersController::class, 'index'])->name('voucher-orders.index');
        Route::get('voucher-orders/{voucherOrder}/comment', [VoucherOrdersController::class, 'showComment'])->name('voucher-orders.comment.show')->whereNumber('voucherOrder');
        Route::post('voucher-orders/{voucherOrder}/comment', [VoucherOrdersController::class, 'updateComment'])->name('voucher-orders.comment.update')->whereNumber('voucherOrder');
        Route::patch('voucher-orders/{voucherOrder}/status', [VoucherOrdersController::class, 'updateStatus'])->name('voucher-orders.update-status')->whereNumber('voucherOrder');
        Route::get('voucher-orders/{voucherOrder}/status-history', [VoucherOrdersController::class, 'statusHistory'])->name('voucher-orders.status-history')->whereNumber('voucherOrder');
        Route::get('voucher-orders/{voucherOrder}/pdf', [VoucherOrdersController::class, 'pdf'])->name('voucher-orders.pdf')->whereNumber('voucherOrder');
        // Guest booking link (tour, camp, trip or voucher): send it, or turn it off and send a new one.
        Route::post('booking-links/{type}/{id}/send', [GuestBookingLinksController::class, 'send'])->name('booking-links.send')->whereIn('type', ['tour', 'camp', 'trip', 'voucher'])->whereNumber('id');
        Route::post('booking-links/{type}/{id}/revoke', [GuestBookingLinksController::class, 'revoke'])->name('booking-links.revoke')->whereIn('type', ['tour', 'camp', 'trip', 'voucher'])->whereNumber('id');

        Route::get('vacation-reviews', [VacationReviewsController::class, 'index'])->name('vacation-reviews.index');
        Route::get('vacation-reviews/create', [VacationReviewsController::class, 'create'])->name('vacation-reviews.create');
        Route::post('vacation-reviews', [VacationReviewsController::class, 'store'])->name('vacation-reviews.store');

        Route::prefix('finance')->name('finance.')->group(function () {
            Route::get('analytics', [FinanceController::class, 'analytics'])->name('analytics');
            Route::get('invoices', [FinanceController::class, 'invoices'])->name('invoices');
            Route::get('invoices/export', [FinanceController::class, 'exportInvoices'])->name('invoices.export');
            Route::patch('{source}/{id}/invoice', [FinanceController::class, 'updateInvoice'])
                ->where('source', '^(booking|trip|camp_vacation|voucher)$')
                ->name('update-invoice');
            Route::patch('{source}/{id}/paid', [FinanceController::class, 'updatePaid'])
                ->where('source', '^(booking|trip|camp_vacation|voucher)$')
                ->name('update-paid');
        });

        Route::get('financial/dashboard', [FinancialDashboardController::class, 'index'])->name('financial.dashboard');
        Route::get('financial/dashboard/export', [FinancialDashboardController::class, 'export'])->name('financial.dashboard.export');

        Route::prefix('strategy')->name('strategy.')->group(function () {
            Route::get('/', [StrategyController::class, 'index'])->name('index');
            Route::get('/supply-gaps', [StrategyController::class, 'supplyGaps'])->name('supply-gaps');
            Route::get('/content-coverage', [StrategyController::class, 'contentCoverage'])->name('content-coverage');
        });

        Route::prefix('payments')->name('payments.')->group(function () {
            Route::get('/', [AdminPaymentsController::class, 'index'])->name('index');
            Route::get('/showoutpayments/{id}', [AdminPaymentsController::class, 'showoutpayments'])->name('showoutpayments');
            Route::get('/aproveoutpayments/{id}', [AdminPaymentsController::class, 'aproveoutpayments'])->name('aproveoutpayments');
            Route::get('/deletepayments/{id}', [AdminPaymentsController::class, 'deletepayments'])->name('deletepayments');
        });

        Route::resource('vacations', AdminVacationsController::class)->except('show');
        Route::get('vacations/changeVacationStatus/{id}', [AdminVacationsController::class, 'changeVacationStatus'])->name('changeVacationStatus');
        Route::get('vacations/bookings', [AdminVacationsController::class, 'bookings'])->name('vacations.bookings');
        Route::get('vacations/bookings/{booking}', [AdminVacationsController::class, 'show'])->name('vacations.bookings.show');
        Route::get('vacations/{id}/{slug}', [VacationsController::class, 'show'])->name('vacations.show');

        Route::prefix('settings')->name('settings.')->group(function () {
            // Canonical listing-attribute CRUD
            Route::get('/attributes/{type}', [ListingAttributeController::class, 'index'])->name('attributes.index');
            Route::post('/attributes/{type}', [ListingAttributeController::class, 'store'])->name('attributes.store');
            Route::put('/attributes/{type}/{id}', [ListingAttributeController::class, 'update'])->name('attributes.update');
            Route::delete('/attributes/{type}/{id}', [ListingAttributeController::class, 'destroy'])->name('attributes.destroy');

            // Legacy bookmarks — same controller, old route names preserved
            Route::get('/targets', [ListingAttributeController::class, 'legacyIndex'])->defaults('legacySlug', 'targets')->name('targetindex');
            Route::post('/storetarget', [ListingAttributeController::class, 'legacyStore'])->defaults('legacySlug', 'targets')->name('storetarget');
            Route::put('/updatetarget/{id}', [ListingAttributeController::class, 'legacyUpdate'])->defaults('legacySlug', 'targets')->name('updatetarget');
            Route::get('/deletetarget/{id}', [ListingAttributeController::class, 'legacyDestroy'])->defaults('legacySlug', 'targets')->name('deletetarget');

            Route::get('/methods', [ListingAttributeController::class, 'legacyIndex'])->defaults('legacySlug', 'methods')->name('methodindex');
            Route::post('/storemethod', [ListingAttributeController::class, 'legacyStore'])->defaults('legacySlug', 'methods')->name('storemethod');
            Route::put('/updatemethod/{id}', [ListingAttributeController::class, 'legacyUpdate'])->defaults('legacySlug', 'methods')->name('updatemethod');
            Route::get('/deletemethod/{id}', [ListingAttributeController::class, 'legacyDestroy'])->defaults('legacySlug', 'methods')->name('deletemethod');

            Route::get('/waters', [ListingAttributeController::class, 'legacyIndex'])->defaults('legacySlug', 'waters')->name('waterindex');
            Route::post('/storewater', [ListingAttributeController::class, 'legacyStore'])->defaults('legacySlug', 'waters')->name('storewater');
            Route::put('/updatewater/{id}', [ListingAttributeController::class, 'legacyUpdate'])->defaults('legacySlug', 'waters')->name('updatewater');
            Route::get('/deletewater/{id}', [ListingAttributeController::class, 'legacyDestroy'])->defaults('legacySlug', 'waters')->name('deletewater');

            Route::get('/inclussions', [ListingAttributeController::class, 'legacyIndex'])->defaults('legacySlug', 'inclussions')->name('inclussionindex');
            Route::post('/storeinclussion', [ListingAttributeController::class, 'legacyStore'])->defaults('legacySlug', 'inclussions')->name('storeinclussion');
            Route::put('/updateinclussion/{id}', [ListingAttributeController::class, 'legacyUpdate'])->defaults('legacySlug', 'inclussions')->name('updateinclussion');
            Route::get('/deleteinclussion/{id}', [ListingAttributeController::class, 'legacyDestroy'])->defaults('legacySlug', 'inclussions')->name('deleteinclussion');

            Route::get('/fishingfrom', [ListingAttributeController::class, 'legacyIndex'])->defaults('legacySlug', 'fishingfrom')->name('fishingfromindex');
            Route::post('/storefishingfrom', [ListingAttributeController::class, 'legacyStore'])->defaults('legacySlug', 'fishingfrom')->name('storefishingfrom');
            Route::put('/updatefishingfrom/{id}', [ListingAttributeController::class, 'legacyUpdate'])->defaults('legacySlug', 'fishingfrom')->name('updatefishingfrom');
            Route::get('/deletefishingfrom/{id}', [ListingAttributeController::class, 'legacyDestroy'])->defaults('legacySlug', 'fishingfrom')->name('deletefishingfrom');

            Route::get('/fishingtype', [ListingAttributeController::class, 'legacyIndex'])->defaults('legacySlug', 'fishingtype')->name('fishingtypeindex');
            Route::post('/storefishingtype', [ListingAttributeController::class, 'legacyStore'])->defaults('legacySlug', 'fishingtype')->name('storefishingtype');
            Route::put('/updatefishingtype/{id}', [ListingAttributeController::class, 'legacyUpdate'])->defaults('legacySlug', 'fishingtype')->name('updatefishingtype');
            Route::get('/deletefishingtype/{id}', [ListingAttributeController::class, 'legacyDestroy'])->defaults('legacySlug', 'fishingtype')->name('deletefishingtype');

            Route::get('/equipment', [ListingAttributeController::class, 'legacyIndex'])->defaults('legacySlug', 'equipment')->name('equipmentindex');
            Route::post('/storeequipment', [ListingAttributeController::class, 'legacyStore'])->defaults('legacySlug', 'equipment')->name('storeequipment');
            Route::put('/updateequipment/{id}', [ListingAttributeController::class, 'legacyUpdate'])->defaults('legacySlug', 'equipment')->name('updatefishingequipment');
            Route::get('/deleteequipment/{id}', [ListingAttributeController::class, 'legacyDestroy'])->defaults('legacySlug', 'equipment')->name('deleteequipment');

            Route::get('/levels', [ListingAttributeController::class, 'legacyIndex'])->defaults('legacySlug', 'levels')->name('levelindex');
            Route::post('/storelevel', [ListingAttributeController::class, 'legacyStore'])->defaults('legacySlug', 'levels')->name('storelevel');
            Route::put('/updatelevel/{id}', [ListingAttributeController::class, 'legacyUpdate'])->defaults('legacySlug', 'levels')->name('updatelevel');
            Route::get('/deletelevel/{id}', [ListingAttributeController::class, 'legacyDestroy'])->defaults('legacySlug', 'levels')->name('deletelevel');

            Route::get('/boat-extras', [ListingAttributeController::class, 'legacyIndex'])->defaults('legacySlug', 'boat-extras')->name('boat-extras.index');
            Route::post('/boat-extras', [ListingAttributeController::class, 'legacyStore'])->defaults('legacySlug', 'boat-extras')->name('boat-extras.store');
            Route::put('/boat-extras/{id}', [ListingAttributeController::class, 'legacyUpdate'])->defaults('legacySlug', 'boat-extras')->name('boat-extras.update');
            Route::delete('/boat-extras/{id}', [ListingAttributeController::class, 'legacyDestroy'])->defaults('legacySlug', 'boat-extras')->name('boat-extras.destroy');

            Route::get('/facilities', [ListingAttributeController::class, 'legacyIndex'])->defaults('legacySlug', 'facilities')->name('facilities.index');
            Route::post('/facilities', [ListingAttributeController::class, 'legacyStore'])->defaults('legacySlug', 'facilities')->name('facilities.store');
            Route::put('/facilities/{id}', [ListingAttributeController::class, 'legacyUpdate'])->defaults('legacySlug', 'facilities')->name('facilities.update');
            Route::delete('/facilities/{id}', [ListingAttributeController::class, 'legacyDestroy'])->defaults('legacySlug', 'facilities')->name('facilities.destroy');

            Route::get('/kitchen-equipment', [ListingAttributeController::class, 'legacyIndex'])->defaults('legacySlug', 'kitchen-equipment')->name('kitchen-equipment.index');
            Route::post('/kitchen-equipment', [ListingAttributeController::class, 'legacyStore'])->defaults('legacySlug', 'kitchen-equipment')->name('kitchen-equipment.store');
            Route::put('/kitchen-equipment/{id}', [ListingAttributeController::class, 'legacyUpdate'])->defaults('legacySlug', 'kitchen-equipment')->name('kitchen-equipment.update');
            Route::delete('/kitchen-equipment/{id}', [ListingAttributeController::class, 'legacyDestroy'])->defaults('legacySlug', 'kitchen-equipment')->name('kitchen-equipment.destroy');

            Route::post('/scheduled-tasks/custom', [ScheduledTasksController::class, 'storeCustom'])->name('scheduled-tasks.custom.store');
            Route::put('/scheduled-tasks/custom/{customScheduledTask}', [ScheduledTasksController::class, 'updateCustom'])->name('scheduled-tasks.custom.update');
            Route::delete('/scheduled-tasks/custom/{customScheduledTask}', [ScheduledTasksController::class, 'destroyCustom'])->name('scheduled-tasks.custom.destroy');

            Route::get('/scheduled-tasks', [ScheduledTasksController::class, 'index'])->name('scheduled-tasks.index');
            Route::put('/scheduled-tasks/{key}', [ScheduledTasksController::class, 'update'])->name('scheduled-tasks.update');

            Route::get('/emailmaintenance', [GuidingsSettingController::class, 'emailmaintenance'])->name('emailmaintenance');
            Route::get('/email-preview/{template}/{locale}', [GuidingsSettingController::class, 'emailPreview'])->name('email.preview');
            Route::get('/email-preview-ajax/{template}/{locale}', [GuidingsSettingController::class, 'emailPreviewAjax'])->name('email.preview.ajax');
        });

        Route::get('/translation/create', [TranslationController::class, 'create'])->name('translation.create');

        Route::get('employees/trashed', [EmployeesController::class, 'trashed'])->name('employees.trashed');
        Route::post('employees/trashed/{id}/restore', [EmployeesController::class, 'restore'])->name('employees.restore');
        Route::post('employees/{employee}/reset-password', [EmployeesController::class, 'resetPassword'])->name('employees.reset-password');
        Route::resource('employees', EmployeesController::class);

        Route::prefix('blog')->name('blog.')->group(function () {
            Route::resource('threads', AdminThreadsController::class);
            Route::get('threads/{thread}/delete', [AdminThreadsController::class, 'delete'])->name('delete');
            Route::resource('categories', AdminCategoriesController::class);
            Route::get('categories/{category}/delete', [AdminCategoriesController::class, 'delete'])->name('category.delete');
        });

        Route::prefix('newblog')->name('newblog.')->group(function () {
            Route::resource('threads', AdminGuideThreadsController::class);
            Route::get('threads/{thread}/delete', [AdminGuideThreadsController::class, 'delete'])->name('delete');
        });

        Route::prefix('category')->name('category.')->group(function () {
            Route::get('/', [AdminCategoryHubController::class, 'index'])->name('hub');
            Route::get('destination-hub', [AdminCategoryDestinationHubController::class, 'edit'])->name('destination-hub.edit');
            Route::put('destination-hub', [AdminCategoryDestinationHubController::class, 'update'])->name('destination-hub.update');
            Route::get('destination-hub/language-data', [AdminCategoryDestinationHubController::class, 'getLanguageData'])->name('destination-hub.language-data');
            Route::post('destination-hub/autosave', [AdminCategoryDestinationHubController::class, 'autosave'])->name('destination-hub.autosave');

            Route::get('country/{id}/translation', [AdminCategoryCountryController::class, 'getTranslation'])->name('country.translation');
            Route::get('country/{id}/language-data', [AdminCategoryCountryController::class, 'getLanguageData'])->name('country.language-data');
            Route::post('country/{id}/autosave', [AdminCategoryCountryController::class, 'autosave'])->name('country.autosave');
            Route::get('region/{id}/translation', [AdminCategoryRegionController::class, 'getTranslation'])->name('region.translation');
            Route::get('region/{id}/language-data', [AdminCategoryRegionController::class, 'getLanguageData'])->name('region.language-data');
            Route::post('region/{id}/autosave', [AdminCategoryRegionController::class, 'autosave'])->name('region.autosave');
            Route::get('city/{id}/translation', [AdminCategoryCityController::class, 'getTranslation'])->name('city.translation');
            Route::get('city/{id}/language-data', [AdminCategoryCityController::class, 'getLanguageData'])->name('city.language-data');
            Route::post('city/{id}/autosave', [AdminCategoryCityController::class, 'autosave'])->name('city.autosave');
            Route::resource('country', AdminCategoryCountryController::class);
            Route::resource('region', AdminCategoryRegionController::class);
            Route::resource('city', AdminCategoryCityController::class);
            Route::resource('methods', AdminCategoryMethodsController::class);
            Route::post('methods/toggle-favorite', [AdminCategoryMethodsController::class, 'toggleFavorite'])->name('methods.toggle-favorite');
            Route::get('methods/{id}/language-data', [AdminCategoryMethodsController::class, 'getLanguageData'])->name('methods.language-data');
            Route::post('methods/{id}/autosave', [AdminCategoryMethodsController::class, 'autosave'])->name('methods.autosave');
            Route::resource('target-fish', AdminCategoryTargetFishController::class);
            Route::post('target-fish/toggle-favorite', [AdminCategoryTargetFishController::class, 'toggleFavorite'])->name('target-fish.toggle-favorite');
            Route::get('target-fish/{id}/language-data', [AdminCategoryTargetFishController::class, 'getLanguageData'])->name('target-fish.language-data');
            Route::post('target-fish/{id}/autosave', [AdminCategoryTargetFishController::class, 'autosave'])->name('target-fish.autosave');
        });

        Route::get('request-as-guide', [GuideRequestsController::class, 'index'])->name('guide-requests.index');
        Route::post('guide-requests/{guideRequest}/approve', [GuideRequestReviewController::class, 'approve'])->name('guide-requests.approve');
        Route::post('guide-requests/{guideRequest}/reject', [GuideRequestReviewController::class, 'reject'])->name('guide-requests.reject');

        Route::get('guide-certificates', [GuideCertificatesController::class, 'index'])->name('guide-certificates.index');
        Route::get('guide-certificates/{certificate}/file', [GuideCertificatesController::class, 'file'])->name('guide-certificates.file');
        Route::post('guide-certificates/{certificate}/verify', [GuideCertificatesController::class, 'verify'])->name('guide-certificates.verify');
        Route::post('guide-certificates/{certificate}/reject', [GuideCertificatesController::class, 'reject'])->name('guide-certificates.reject');
        Route::get('guide-billing', [GuideBillingVerificationsController::class, 'index'])->name('guide-billing.index');
        Route::post('guide-billing/{guide}/approve', [GuideBillingVerificationsController::class, 'approve'])->whereNumber('guide')->name('guide-billing.approve');
        Route::post('guide-billing/{guide}/reject', [GuideBillingVerificationsController::class, 'reject'])->whereNumber('guide')->name('guide-billing.reject');

        Route::get('email-logs', [EmailLogsController::class, 'index'])->name('email-logs.index');
        Route::get('email-logs/{emailLog}', [EmailLogsController::class, 'show'])->name('email-logs.show');
        Route::get('reviews', [ReviewsController::class, 'index'])->name('reviews.index');
        Route::get('reviews/{review}', [ReviewsController::class, 'show'])->name('reviews.show');
        Route::get('support-tickets', [SupportTicketsController::class, 'index'])->name('support-tickets.index');
        Route::get('support-tickets/{ticket}', [SupportTicketsController::class, 'show'])->whereNumber('ticket')->name('support-tickets.show');
        Route::post('support-tickets/{ticket}/reply', [SupportTicketsController::class, 'reply'])->whereNumber('ticket')->name('support-tickets.reply');
        Route::post('support-tickets/{ticket}/close', [SupportTicketsController::class, 'close'])->whereNumber('ticket')->name('support-tickets.close');
        Route::post('support-tickets/{ticket}/reopen', [SupportTicketsController::class, 'reopen'])->whereNumber('ticket')->name('support-tickets.reopen');
        Route::get('support-tickets/files/{attachment}', [SupportTicketsController::class, 'file'])->whereNumber('attachment')->name('support-tickets.file');
        Route::get('contact-requests', [ContactRequestsController::class, 'index'])->name('contact-requests.index');
        Route::get('contact-requests/{contactSubmission}/comment', [ContactRequestsController::class, 'showComment'])->name('contact-requests.comment.show');
        Route::post('contact-requests/{contactSubmission}/comment', [ContactRequestsController::class, 'updateComment'])->name('contact-requests.comment.update');
        Route::post('contact-requests/reply', [ContactRequestsController::class, 'sendReply'])->name('contact-requests.reply');
        Route::patch('contact-requests/{contactSubmission}/status', [ContactRequestsController::class, 'updateStatus'])->name('contact-requests.update-status');
        Route::get('contact-requests/{contactSubmission}/status-history', [ContactRequestsController::class, 'statusHistory'])->name('contact-requests.status-history');

        Route::get('product-reports', [ProductReportsController::class, 'index'])->name('product-reports.index');
        Route::get('product-reports/{productReport}/comment', [ProductReportsController::class, 'showComment'])->name('product-reports.comment.show');
        Route::post('product-reports/{productReport}/comment', [ProductReportsController::class, 'updateComment'])->name('product-reports.comment.update');
        Route::patch('product-reports/{productReport}/status', [ProductReportsController::class, 'updateStatus'])->name('product-reports.update-status');
        Route::get('product-reports/{productReport}/status-history', [ProductReportsController::class, 'statusHistory'])->name('product-reports.status-history');

        Route::get('newsletter-subscribers', [NewsletterSubscribersController::class, 'index'])->name('newsletter-subscribers.index');
        Route::delete('newsletter-subscribers/{newsletter}', [NewsletterSubscribersController::class, 'destroy'])->name('newsletter-subscribers.destroy');

        // Offer & booking confirmation builder (Admin › Sales › Offers).
        Route::prefix('sales/offers')->name('sales.offers.')->controller(SalesDocumentsController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create');
            Route::get('/{document}', 'edit')->whereNumber('document')->name('edit');
            Route::post('/{document}/duplicate', 'duplicate')->whereNumber('document')->name('duplicate');
            Route::post('/{document}/decline', 'decline')->whereNumber('document')->name('decline');
            Route::post('/{document}/cancel', 'cancel')->whereNumber('document')->name('cancel');
            Route::post('/from-camp-request/{campVacationBooking}', 'fromCampRequest')->name('from-camp-request');
            Route::post('/from-trip-request/{tripBooking}', 'fromTripRequest')->name('from-trip-request');
        });

        // Sales CRM (Admin › Sales): To do today, All requests, case page, Add case. Behind CRM_ENABLED.
        Route::prefix('sales/crm')->name('sales.crm.')->middleware(EnsureCrmEnabled::class)->group(function () {
            Route::get('/today', TodayController::class)->name('today');
            Route::get('/cases', [CasesController::class, 'index'])->name('cases.index');
            Route::get('/cases/create', [CasesController::class, 'create'])->name('cases.create');
            Route::post('/cases', [CasesController::class, 'store'])->name('cases.store');
            Route::get('/cases/{crmCase}', [CasesController::class, 'show'])->whereNumber('crmCase')->name('cases.show');
            Route::controller(CaseActionsController::class)->prefix('/cases/{crmCase}')->whereNumber('crmCase')->name('cases.')->group(function () {
                Route::post('/status', 'status')->name('status');
                Route::post('/follow-up', 'followUp')->name('follow-up');
                Route::post('/owner', 'owner')->name('owner');
                Route::post('/notes', 'note')->name('note');
                Route::post('/tasks/{taskKey}/done', 'taskDone')->where('taskKey', '[a-z0-9_]+')->name('task-done');
            });
            Route::controller(CaseProductController::class)->prefix('/cases/{crmCase}')->whereNumber('crmCase')->name('cases.')->group(function () {
                Route::post('/tour/accept', 'acceptTour')->name('tour.accept');
                Route::post('/tour', 'updateTour')->name('tour.update');
                Route::post('/offers', 'startOffer')->name('offers.store');
                Route::get('/offers/{document}', 'editOffer')->whereNumber('document')->name('offers.edit');
                Route::post('/voucher/convert', 'convertVoucher')->name('voucher.convert');
                Route::post('/hand-over', 'handOver')->name('hand-over');
                Route::post('/email', 'email')->name('email');
                Route::post('/details', 'details')->name('details');
            });
        });

        // Editable customer texts of the offer builder (Admin › Sales › Texts).
        Route::get('sales/texts', [SalesTextsController::class, 'index'])->name('sales.texts.index');
        Route::put('sales/texts', [SalesTextsController::class, 'update'])->name('sales.texts.update');

        // Former camps-only offer prototype: its offers were imported into sales documents
        // (sales:import-custom-camp-offers), so its pages lead to the new builder.
        Route::prefix('offer-sendout')->name('offer-sendout.')->group(function () {
            Route::get('/', fn () => redirect()->route('admin.sales.offers.index'))->name('index');
            Route::get('/create', fn () => redirect()->route('admin.sales.offers.create'))->name('create');
            Route::get('/custom-camp-offers/{customCampOffer}', [OfferSendoutController::class, 'getCustomCampOffer'])->name('custom-camp-offers.show');
            Route::patch('/custom-camp-offers/{customCampOffer}/status', [OfferSendoutController::class, 'updateStatus'])->name('custom-camp-offers.update-status');
            Route::post('/custom-camp-offers/{customCampOffer}/follow-up', [OfferSendoutController::class, 'sendFollowUp'])->name('custom-camp-offers.follow-up');
            Route::get('/camp-options/{camp}', [OfferSendoutController::class, 'campOptions'])->name('camp-options');
            Route::post('/preview', [OfferSendoutController::class, 'preview'])->name('preview');
            Route::post('/send', [OfferSendoutController::class, 'send'])->name('send');
        });
    });
});

Route::middleware(['web', 'auth:employees'])->group(function () {
    Route::get('/api/admin/financial-dashboard', [FinancialDashboardController::class, 'data'])
        ->name('admin.api.financial-dashboard');
});
