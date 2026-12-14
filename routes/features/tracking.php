<?php

/*
|--------------------------------------------------------------------------
| Public tracking feature routes
|--------------------------------------------------------------------------
| Auto-included by routes/web.php before the mirror fallback. Existing
| tracking routes stay in routes/web.php; this file only adds the public
| proof-of-delivery file endpoint used by the delivered tracking result.
|
| Delivered POD is public by business requirement: the route is deliberately
| unauthenticated, but it only ever serves a file when the shipment is
| delivered and the private-storage file exists.
*/

use App\Http\Controllers\Portal\PublicController;
use Illuminate\Support\Facades\Route;

Route::get('/portal/track/pod/{tracking}/{kind}', [PublicController::class, 'trackPod'])
    ->where('kind', 'photo|signature')
    ->name('portal.track.pod');

Route::get('/portal/track/event/{event}/photo', [PublicController::class, 'trackEventPhoto'])
    ->name('portal.track.eventPhoto');
