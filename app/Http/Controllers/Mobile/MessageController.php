<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Pages\MessageController as PagesMessageController;
use App\Models\User;

/**
 * Internal messages on the phone: the same inbox, threads and rules as the desktop
 * (Pages\MessageController), with phone screens and /m/messages links.
 */
class MessageController extends PagesMessageController
{
    protected string $views  = 'mobile.messages.';
    protected string $routes = 'mobile.messages.';

    /** New message (on desktop it's a pop-up on the inbox; on the phone its own screen). */
    public function create(\Illuminate\Http\Request $request)
    {
        $to = $request->integer('to') ? User::find($request->integer('to'), ['id', 'name']) : null;

        return view('mobile.messages.create', ['to' => $to]);
    }
}
