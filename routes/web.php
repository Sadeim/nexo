<?php

use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Frontend\BarberController;
use App\Http\Controllers\Frontend\BlogController;
use App\Http\Controllers\Frontend\BookingPageController;
use App\Http\Controllers\Frontend\HomeController;
use App\Http\Controllers\Frontend\MessageController;
use App\Http\Controllers\Webhooks\NexoPosWebhookController;
use App\Http\Controllers\Webhooks\PlutoPayWebhookController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// PlutoPay Terminal webhooks (public; secured by HMAC signature, CSRF-exempt).
Route::post('webhooks/plutopay', [PlutoPayWebhookController::class, 'handle'])
    ->name('webhooks.plutopay');

// Nexo POS (Flutter) PlutoPay webhooks — isolated endpoint, own handler.
Route::post('webhooks/nexo-pos-plutopay', [NexoPosWebhookController::class, 'handle'])
    ->name('webhooks.nexo_pos_plutopay');

// Auth::routes();
// Route::get('verify_otp_form', [RegisterController::class, 'showOtpForm'])->name('verify_otp_form');
// Route::post('verify_otp', [RegisterController::class, 'verifyOtp'])->name('verify_otp');
// Route::post('resend_otp', [RegisterController::class, 'resendOtp'])->name('otp.resend');
// Route::get('password/reset', [PasswordResetController::class, 'showResetForm'])->name('password.request');
// Route::post('password/email', [PasswordResetController::class, 'sendResetLinkEmail'])->name('password.email');

// Route::post('login', [LoginController::class, 'login'])->name('login');
// Route::post('register', [RegisterController::class, 'register'])->name('register');
// Route::post('send_reset_otp', [ForgotPasswordController::class, 'sendResetOTPCode'])->name('send_reset_otp');
// Route::post('reset_password', [ForgotPasswordController::class, 'resetPassword'])->name('reset_password');

Route::get('/', [HomeController::class, 'home'])->name('home');
Route::get('/service', [HomeController::class, 'services'])->name('services');
Route::get('/gallery', [HomeController::class, 'gallery'])->name('gallery');

Route::get('/barbers', [BarberController::class, 'index'])->name('barbers.index');
Route::get('/barbers/{slug}', [BarberController::class, 'show'])->name('barbers.show');

/*
 * The booking page. Every "Book" control on the site links here — with
 * ?barber=slug or ?service=id where it knows which — instead of opening a
 * modal. The endpoints it posts to are the same three the modal used, below,
 * unchanged.
 */
Route::get('/book', [BookingPageController::class, 'show'])->name('book');

/*
 * After a booking: /book/confirmed reads, once, the id the booking left in
 * this browser's session and redirects to its signed confirmation. The
 * confirmation and its .ics are signed so they cannot be found by counting;
 * a bad signature is a 404 (see BookingPageController::receipt).
 */
Route::get('/book/confirmed', [BookingPageController::class, 'confirmed'])->name('book.confirmed');
Route::get('/book/confirmed/{booking}', [BookingPageController::class, 'receipt'])
    ->whereNumber('booking')
    ->name('book.receipt');
Route::get('/book/confirmed/{booking}/calendar.ics', [BookingPageController::class, 'calendar'])
    ->whereNumber('booking')
    ->name('book.calendar');

Route::get('contact_us', [HomeController::class, 'contactUs'])->name('contact');
Route::post('contact_us/store', [HomeController::class, 'contactStore'])->name('contact.submit');
Route::post('consult', [HomeController::class, 'storeConsultation'])->name('consult.store');
Route::post('subscribe', [HomeController::class, 'storeNewsletter'])->name('newsletter.subscribe');

Route::get('services', [HomeController::class, 'getServices'])->name('services.get');
Route::post('bookings', [HomeController::class, 'storeBooking'])->name('bookings.store');

/*
 * Step one of the booking modal. Keeps the phone number of somebody who may
 * never finish, and tells a returning customer's browser what it already
 * knows about them.
 *
 * The named limiter keys on the IP alone. A bare throttle:10,1 would key on
 * the request fingerprint, which is fine here today but has bitten this
 * codebase before when the same action was mounted at two paths.
 */
Route::post('bookings/identify', [HomeController::class, 'identifyCustomer'])
    ->middleware('throttle:booking-identify')
    ->name('bookings.identify');
Route::get('/bookings/available-slots', [HomeController::class, 'getAvailableSlots'])->name('bookings.booked-slots');

