<?php

use App\Http\Controllers\InstallerController;
use App\Http\Controllers\ServerProofController;
use App\Http\Middleware\EnsureInstallerIsOpen;
use App\Support\ServerProof;
use Illuminate\Support\Facades\Route;

/*
 * Routes without a session: the installer opens before there is a database to keep sessions in, and
 * the others are only asked by machines.
 */

Route::middleware(EnsureInstallerIsOpen::class)->group(function (): void {
    Route::get('pasang', [InstallerController::class, 'show'])->name('installer.show');
    Route::post('pasang/database', [InstallerController::class, 'connectDatabase'])->name('installer.database');
    Route::post('pasang', [InstallerController::class, 'store'])->name('installer.store');
});

Route::get('alamat-server/bukti/{question}', [ServerProofController::class, 'show'])
    ->where('question', '[A-Za-z0-9]{'.ServerProof::QUESTION_LENGTH.'}')
    ->name('server-address.proof');
Route::get('alamat-server/izin-sertifikat', [ServerProofController::class, 'certificate'])->name('server-address.certificate');
