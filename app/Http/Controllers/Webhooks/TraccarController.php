<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\DriverLocationService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Background GPS from the free Traccar Client app on the driver's phone
 * (directors, 4 Dec 2026: the web driver page stops sending GPS when the screen
 * locks or Maps is open). The app keeps sending in the background.
 *
 * The device identifier IS the key: "cet-{userId}-{hmac}", signed with the app
 * key, so nothing new is stored and a guessed id is useless. Same privacy rule as
 * the driver page: a ping is ONLY kept while that driver is on a live job (set
 * off → complete); every other ping is dropped, never stored.
 *
 * Accepts both formats Traccar Client sends: the classic OsmAnd query string
 * (?id=&lat=&lon=&speed=knots&bearing=&accuracy=) and the newer JSON body
 * ({device_id, location:{coords:{latitude, longitude, speed m/s, heading, accuracy}}}).
 */
class TraccarController extends Controller
{
    public static function deviceIdFor(User $driver): string
    {
        return 'cet-'.$driver->id.'-'.substr(hash_hmac('sha256', 'traccar:'.$driver->id, (string) config('app.key')), 0, 10);
    }

    public static function driverFor(?string $deviceId): ?User
    {
        if (! preg_match('/^cet-(\d+)-([a-f0-9]{10})$/', trim((string) $deviceId), $m)) {
            return null;
        }
        $user = User::find((int) $m[1]);

        return $user && hash_equals(self::deviceIdFor($user), trim((string) $deviceId)) ? $user : null;
    }

    public function store(Request $request, DriverLocationService $locations): Response
    {
        $json = (array) $request->json()->all();
        $coords = (array) data_get($json, 'location.coords', []);
        if ($coords) {
            $id = $json['device_id'] ?? null;
            $lat = $coords['latitude'] ?? null;
            $lng = $coords['longitude'] ?? null;
            $speed = isset($coords['speed']) && $coords['speed'] >= 0 ? (float) $coords['speed'] : null; // m/s
            $heading = isset($coords['heading']) && $coords['heading'] >= 0 ? (float) $coords['heading'] : null;
            $accuracy = $coords['accuracy'] ?? null;
        } else {
            $id = $request->input('id', $request->input('deviceid'));
            $lat = $request->input('lat');
            $lng = $request->input('lon', $request->input('lng'));
            $speed = is_numeric($request->input('speed')) ? (float) $request->input('speed') * 0.514444 : null; // knots → m/s
            $heading = is_numeric($request->input('bearing')) ? (float) $request->input('bearing') : null;
            $accuracy = $request->input('accuracy');
        }

        $driver = self::driverFor($id);
        // Always 200 so the app doesn't queue and retry pings we've chosen not to keep.
        if (! $driver || ! is_numeric($lat) || ! is_numeric($lng) || abs((float) $lat) > 90 || abs((float) $lng) > 180) {
            return response('', 200);
        }

        $locations->recordPing($driver, (float) $lat, (float) $lng, array_filter([
            'speed' => $speed, 'heading' => $heading, 'accuracy' => is_numeric($accuracy) ? (float) $accuracy : null,
        ], fn ($v) => $v !== null));

        return response('', 200);
    }
}
