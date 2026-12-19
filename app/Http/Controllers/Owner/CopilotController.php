<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Booth;
use App\Services\CopilotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CopilotController extends Controller
{
    public function __construct(
        protected CopilotService $copilot
    ) {}

    public function chat(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:1000'],
            'booth_id' => ['nullable', 'integer'],
            'history' => ['nullable', 'array', 'max:6'],
            'history.*.role' => ['required_with:history', 'in:user,assistant'],
            'history.*.content' => ['required_with:history', 'string', 'max:3000'],
        ], [
            'message.required' => 'Tulis pertanyaan Anda terlebih dahulu.',
            'message.max' => 'Pertanyaan terlalu panjang (maksimal 1000 karakter).',
        ]);

        $ownerId = $request->user()->effectiveOwnerId();

        // Fokus booth (opsional) — hanya booth milik owner ini yang diterima
        $focusBooth = ! empty($validated['booth_id'])
            ? Booth::where('owner_id', $ownerId)->find($validated['booth_id'])
            : null;

        $result = $this->copilot->chat(
            $ownerId,
            $validated['message'],
            $validated['history'] ?? [],
            $focusBooth
        );

        return response()->json($result);
    }
}
