<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\GuestWorkspaceService;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function __construct(
        private NotificationService $notifications,
        private GuestWorkspaceService $guestWorkspace,
    ) {
    }

    public function register(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|min:2|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8|confirmed',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors(),
            ], 400);
        }

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => $request->password,
            'email_notifications' => true,
        ]);

        $token = $user->createToken('auth_token')->plainTextToken;

        $this->notifications->notify($user, [
            'action' => 'user.registered',
            'entity_type' => 'user',
            'entity_id' => $user->id,
            'title' => 'Welcome aboard',
            'message' => 'Your account was created successfully.',
            'description' => $user->name . ' registered a new account.',
            'notify' => true,
        ]);

        return response()->json([
            'message' => 'User Registered Successfully',
            'user' => $user,
            'token' => $token,
        ], 201);
    }

    public function login(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|string|email',
            'password' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors(),
            ], 400);
        }

        $user = User::where('email', $request->email)->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            return response()->json([
                'message' => 'Invalid Login Credentials',
            ], 401);
        }

        $token = $user->createToken('auth_token')->plainTextToken;

        $this->notifications->notify($user, [
            'action' => 'user.login',
            'entity_type' => 'user',
            'entity_id' => $user->id,
            'title' => 'New login',
            'message' => 'You signed in to Project Management.',
            'description' => $user->name . ' logged in.',
            'notify' => false,
        ], false);

        return response()->json([
            'message' => 'Login Successful',
            'user' => $user,
            'token' => $token,
        ], 200);
    }

    public function guestLogin()
    {
        $guestId = Str::lower(Str::random(10));

        $user = User::create([
            'name' => 'Guest User',
            'email' => "guest.{$guestId}@guest.local",
            'password' => Str::random(32),
            'email_notifications' => false,
            'is_guest' => true,
        ]);

        $this->guestWorkspace->seed($user);

        $token = $user->createToken('guest_token')->plainTextToken;

        $this->notifications->notify($user, [
            'action' => 'user.guest_login',
            'entity_type' => 'user',
            'entity_id' => $user->id,
            'title' => 'Guest session started',
            'message' => 'You are exploring Project Management as a guest.',
            'description' => 'Guest user signed in.',
            'notify' => false,
        ], false);

        return response()->json([
            'message' => 'Guest login successful',
            'user' => $user,
            'token' => $token,
        ], 200);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Logged Out Successfully',
        ], 200);
    }
}
