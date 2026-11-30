<?php

namespace App\Exceptions;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

class RoomUnavailableException extends RuntimeException
{
    protected $message = 'That room is no longer available for the selected dates. Please choose another room.';

    public function render(Request $request): RedirectResponse
    {
        return back()->withErrors(['room' => $this->getMessage()])->withInput();
    }
}
