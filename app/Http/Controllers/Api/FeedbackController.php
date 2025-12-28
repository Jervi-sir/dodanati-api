<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Feedback;
use Illuminate\Http\Request;

class FeedbackController extends Controller
{
    public function store(Request $request)
    {
        $validated = $request->validate([
            'message' => 'required|string|max:5000',
            'email' => 'nullable|email|max:255',
            'device_uuid' => 'required|string|max:255',
            'meta' => 'nullable|array'
        ]);

        $feedback = Feedback::create($validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Feedback saved.',
            'data' => $feedback
        ], 201);
    }
}