<?php

namespace App\Http\Controllers\Assistant;

use App\Assistant\AssistantService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChatController extends Controller
{
    public function __invoke(Request $request, AssistantService $assistant): JsonResponse
    {
        if (is_string($request->input('message'))) {
            $request->merge(['message' => trim($request->input('message'))]);
        }
        $data = $request->validate([
            'message' => ['required', 'string', 'min:2', 'max:1000'],
            'page' => ['nullable', 'string', 'max:100'],
            'history' => ['sometimes', 'array', 'max:6'],
            'history.*.role' => ['required', 'in:user,assistant'],
            'history.*.text' => ['required', 'string', 'max:1000'],
        ]);

        return response()->json($assistant->answer(
            $request->user(),
            trim($data['message']),
            $data['history'] ?? [],
            $data['page'] ?? null,
        ));
    }
}
