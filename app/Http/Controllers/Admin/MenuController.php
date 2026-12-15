<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\AdminNav;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * "Customise menu": each director pins their favourite pages to the top of the
 * menu and picks the four shortcuts on the phone's bottom bar. Only changes what
 * THEY see; stored per user (AdminNav::savePrefs).
 */
class MenuController extends Controller
{
    public function edit(Request $request): View
    {
        $u = $request->user();
        abort_unless($u?->isAdmin(), 403);

        return view('admin.menu.customise', [
            'sections' => AdminNav::forUser($u),
            'prefs' => AdminNav::prefs($u),
            'maxPins' => AdminNav::MAX_PINS,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $u = $request->user();
        abort_unless($u?->isAdmin(), 403);

        $data = $request->validate([
            'pins' => ['array', 'max:'.AdminNav::MAX_PINS],
            'pins.*' => ['string', 'max:40'],
            'bar' => ['required', 'array', 'size:4'],
            'bar.*' => ['required', 'string', 'max:40', 'distinct'],
        ], [
            'pins.max' => 'You can pin up to '.AdminNav::MAX_PINS.' pages.',
            'bar.*.distinct' => 'Pick four different shortcuts for the bottom bar.',
        ]);

        AdminNav::savePrefs($u, $data['pins'] ?? [], $data['bar']);

        return redirect()->route('menu.customise')->with('status', 'Menu saved.');
    }

    public function reset(Request $request): RedirectResponse
    {
        $u = $request->user();
        abort_unless($u?->isAdmin(), 403);
        AdminNav::savePrefs($u, [], AdminNav::DEFAULT_BAR);

        return redirect()->route('menu.customise')->with('status', 'Menu back to normal.');
    }
}
