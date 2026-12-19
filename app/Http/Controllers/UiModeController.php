<?php

/*
 * Author and Developer: Nikolay Reyzvikh (Николай Рейзвих).
 * Copyright (c) 2026 Nikolay Reyzvikh. All rights reserved.
 * Developed with the use of Claude.
 */

namespace App\Http\Controllers;

use App\Support\UiModes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UiModeController extends Controller
{
    /** Classic or Haverim, kept with the member on every device. */
    public function update(Request $request): RedirectResponse
    {
        $mode = $request->validate(['mode' => ['required', 'string', Rule::in(UiModes::ALL)]])['mode'];
        $request->user()->forceFill(['ui_mode' => $mode])->save();

        return back();
    }
}
