<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ProfileController extends Controller
{
    public function __construct(private NotificationService $notifications)
    {
    }

    public function show(Request $request)
    {
        return response()->json($request->user(), 200);
    }

    public function update(Request $request)
    {
        $user = $request->user();

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|min:2|max:255',
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($user->id),
            ],
            'email_notifications' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors(),
            ], 400);
        }

        $user->name = $request->name;
        $user->email = $request->email;
        if ($request->has('email_notifications')) {
            $user->email_notifications = $request->boolean('email_notifications');
        }
        $user->save();

        $this->notifications->notify($user, [
            'action' => 'profile.updated',
            'entity_type' => 'user',
            'entity_id' => $user->id,
            'title' => 'Profile updated',
            'message' => 'Your profile details were saved.',
            'description' => $user->name . ' updated their profile.',
            'notify' => true,
        ]);

        return response()->json([
            'message' => 'Profile updated successfully',
            'user' => $user,
        ], 200);
    }

    public function updatePassword(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'current_password' => 'required|string',
            'password' => 'required|string|min:8|confirmed',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors(),
            ], 400);
        }

        $user = $request->user();

        if (!Hash::check($request->current_password, $user->password)) {
            return response()->json([
                'message' => 'Current password is incorrect',
            ], 400);
        }

        $user->password = $request->password;
        $user->save();

        $this->notifications->notify($user, [
            'action' => 'profile.password_updated',
            'entity_type' => 'user',
            'entity_id' => $user->id,
            'title' => 'Password changed',
            'message' => 'Your password was updated.',
            'description' => $user->name . ' changed their password.',
            'notify' => true,
        ]);

        return response()->json([
            'message' => 'Password updated successfully',
        ], 200);
    }
}
