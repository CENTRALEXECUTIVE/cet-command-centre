<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Recognise a typed phone number for the booking form, with no country picker:
 * where it's from and how it should be laid out, the way WhatsApp shows a
 * contact (directors, 16 Dec 2026). Read-only; nothing is saved here.
 */
class PhoneLookupController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $raw = trim((string) $request->query('n', ''));
        $e164 = Phone::e164(Phone::normalise($raw));
        if ($raw === '' || $e164 === null) {
            // Can't be placed (e.g. ten bare digits that aren't a US number): say why.
            return response()->json(['ok' => false, 'problem' => $raw === '' ? null : Phone::problem($raw)]);
        }

        $region = Phone::region($e164);
        $place = Phone::location($e164)
            ?? ($region === 'GB' ? 'United Kingdom' : null);

        return response()->json([
            'ok' => true,
            'e164' => $e164,
            'display' => Phone::display($e164),
            'place' => $place,
            'flag' => $region ? Phone::flag($region) : '',
            'problem' => Phone::problem($raw),
        ]);
    }
}
