<?php

use App\Http\Controllers\Api\{AuthController, BookingController, CatalogController, CustomerExtrasController, FinanceController, InventoryController, ManagementController, VehicleController};
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('health', fn()=>response()->json(['success'=>true,'message'=>'MotoCare API','data'=>['version'=>'1.0']]));
    Route::prefix('auth')->middleware('throttle:10,1')->group(function () {
        Route::post('register',[AuthController::class,'register']);
        Route::post('login',[AuthController::class,'login']);
        Route::post('forgot-password',[AuthController::class,'forgot']);
        Route::post('reset-password',[AuthController::class,'reset']);
    });

    Route::middleware(['auth:sanctum','motocare.role:customer,branch-admin,super-admin','throttle:120,1'])->group(function () {
        Route::get('auth/me',[AuthController::class,'me']);
        Route::patch('auth/me',[AuthController::class,'update']);
        Route::post('auth/logout',[AuthController::class,'logout']);
        Route::post('auth/change-password',[AuthController::class,'changePassword']);
        Route::get('branches',[CatalogController::class,'branches']);
        Route::get('branches/{id}',[CatalogController::class,'branch'])->whereNumber('id');
        Route::get('branches/{id}/services',[CatalogController::class,'branchServices'])->whereNumber('id');
        Route::get('branches/{id}/availability',[CatalogController::class,'slots'])->whereNumber('id');
        Route::get('service-categories',[CatalogController::class,'categories']);
        Route::get('services',[CatalogController::class,'services']);
        Route::get('services/{id}',[CatalogController::class,'service'])->whereNumber('id');

        Route::middleware('motocare.role:customer')->group(function () {
            Route::get('vehicles',[VehicleController::class,'index']);
            Route::post('vehicles',[VehicleController::class,'store']);
            Route::get('vehicles/{id}',[VehicleController::class,'show'])->whereNumber('id');
            Route::patch('vehicles/{id}',[VehicleController::class,'update'])->whereNumber('id');
            Route::delete('vehicles/{id}',[VehicleController::class,'destroy'])->whereNumber('id');
            Route::get('vehicles/{id}/service-history',[VehicleController::class,'history'])->whereNumber('id');
            Route::get('bookings',[BookingController::class,'index']);
            Route::post('bookings',[BookingController::class,'store']);
            Route::get('bookings/{id}',[BookingController::class,'show'])->whereNumber('id');
            Route::post('bookings/{id}/cancel',[BookingController::class,'cancel'])->whereNumber('id');
            Route::get('bookings/{id}/status-history',[BookingController::class,'histories'])->whereNumber('id');
            Route::post('bookings/{id}/review',[CustomerExtrasController::class,'review'])->whereNumber('id');
            Route::get('invoices',[FinanceController::class,'index']);
            Route::get('invoices/{id}',[FinanceController::class,'show'])->whereNumber('id');
            Route::get('payments',[FinanceController::class,'payments']);
            Route::get('service-records',[FinanceController::class,'records']);
            Route::post('notifications/read-all',[CustomerExtrasController::class,'readAll']);
            Route::get('notifications',[CustomerExtrasController::class,'notifications']);
            Route::patch('notifications/{id}/read',[CustomerExtrasController::class,'read'])->whereNumber('id');
            Route::get('maintenance-reminders',[CustomerExtrasController::class,'reminders']);
        });

        foreach (['admin'=>'branch-admin','super-admin'=>'super-admin'] as $prefix=>$role) {
            Route::prefix($prefix)->middleware('motocare.role:'.$role)->group(function () use ($role) {
                Route::get('dashboard',[ManagementController::class,'dashboard']);
                Route::get('reports',[ManagementController::class,'dashboard']);
                Route::get('customers',[ManagementController::class,'customers']);
                Route::get('customers/{id}',[ManagementController::class,'customer'])->whereNumber('id');
                Route::get('vehicles',[ManagementController::class,'vehicles']);
                Route::get('spareparts',[InventoryController::class,'parts']);
                Route::get('inventories',[InventoryController::class,'index']);
                Route::get('inventory-transactions',[InventoryController::class,'movements']);
                Route::put('branches/{branch}/inventory/{part}',[InventoryController::class,'configure'])->whereNumber(['branch','part']);
                Route::post('inventories/{id}/adjust',[InventoryController::class,'adjust'])->whereNumber('id');
                Route::get('activity-logs',[ManagementController::class,'logs']);
                Route::get('bookings',[BookingController::class,'index']);
                Route::get('bookings/{id}',[BookingController::class,'show'])->whereNumber('id');
                Route::get('bookings/{id}/status-history',[BookingController::class,'histories'])->whereNumber('id');
                Route::patch('bookings/{id}/status',[BookingController::class,'status'])->whereNumber('id');
                Route::post('bookings/{id}/assign-mechanic',[BookingController::class,'assign'])->whereNumber('id');
                Route::post('bookings/{id}/reschedule',[BookingController::class,'reschedule'])->whereNumber('id');
                Route::post('bookings/{id}/finish-service',[FinanceController::class,'finish'])->whereNumber('id');
                Route::get('service-records',[FinanceController::class,'records']);
                Route::get('invoices',[FinanceController::class,'index']);
                Route::get('invoices/{id}',[FinanceController::class,'show'])->whereNumber('id');
                Route::post('invoices/{id}/payments',[FinanceController::class,'pay'])->whereNumber('id');
                Route::get('payments',[FinanceController::class,'payments']);
                Route::get('branches/{branch}/services',[ManagementController::class,'branchServices'])->whereNumber('branch');
                Route::put('branches/{branch}/services/{service}',[ManagementController::class,'configureService'])->whereNumber(['branch','service']);
                if ($role==='super-admin') {
                    Route::post('spareparts',[InventoryController::class,'createPart']);
                    Route::patch('spareparts/{id}',[InventoryController::class,'updatePart'])->whereNumber('id');
                    Route::patch('customers/{id}',[ManagementController::class,'updateCustomer'])->whereNumber('id');
                    Route::get('admins',[ManagementController::class,'admins']);
                    Route::post('admins',[ManagementController::class,'createAdmin']);
                    Route::patch('admins/{id}',[ManagementController::class,'updateAdmin'])->whereNumber('id');
                }
                $allowed=$role==='super-admin'?'branches|mechanics|service-categories|services|booking-slots':'mechanics|booking-slots';
                Route::get('{resource}',[ManagementController::class,'index'])->where('resource',$allowed);
                Route::post('{resource}',[ManagementController::class,'store'])->where('resource',$allowed);
                Route::get('{resource}/{id}',[ManagementController::class,'show'])->where('resource',$allowed)->whereNumber('id');
                Route::patch('{resource}/{id}',[ManagementController::class,'update'])->where('resource',$allowed)->whereNumber('id');
                Route::delete('{resource}/{id}',[ManagementController::class,'archive'])->where('resource',$allowed)->whereNumber('id');
            });
        }
    });
});
