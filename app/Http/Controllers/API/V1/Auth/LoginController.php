<?php

namespace App\Http\Controllers\API\V1\Auth;

use App\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request): Response
    {
        abort_unless($request->hasSession(), 419);

        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        $credentials['email'] = strtolower(trim($credentials['email']));

        $signedIn = Auth::guard('web')->attemptWhen(
            $credentials,
            fn (User $user): bool => $user->panelPermissions() !== [],
        );

        if (! $signedIn) {
            throw ValidationException::withMessages([
                'email' => ['Unable to sign in with those credentials.'],
            ]);
        }

        $request->session()->regenerate();

        return response()->noContent();
    }
}
