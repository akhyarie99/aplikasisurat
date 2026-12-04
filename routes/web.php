<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BrandingController;
use App\Http\Controllers\Api\FileStreamController;
use Illuminate\Support\Facades\Route;

Route::get('/branding/logo/{filename}', [BrandingController::class, 'serveLogo'])
    ->name('branding.logo');

Route::get('/profile/avatar/{filename}', [AuthController::class, 'serveAvatar'])
    ->name('profile.avatar');

Route::get('/files/signed/correspondence/{correspondence}', [FileStreamController::class, 'showCorrespondenceFile'])
    ->name('files.signed');

Route::get('/files/signed/attachment', [FileStreamController::class, 'showAttachment'])
    ->name('files.signed-attachment');

Route::get('/{any?}', function () {
    return view('app');
})->where('any', '^(?!api|files|branding|profile/avatar).*$');
