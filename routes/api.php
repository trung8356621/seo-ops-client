<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\ApiController;

Route::middleware(['auth:sanctum'])->get('/user', function (Request $request) {
    $user = $request->user();
    if ($user instanceof \App\Models\User && $user->isPendingAccess()) {
        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'status' => $user->status,
            'is_pending' => true,
            'message' => __('Account registered. Please wait for Owner to grant access.'),
        ]);
    }

    return $user;
});

Route::post('/check-npm', [ApiController::class, 'checkNpm']);
