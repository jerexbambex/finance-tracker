<?php

namespace App\Http\Controllers\Api;

use App\Models\Testimonial;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Reviews the user writes about Penniepal. Each is checked by the team before it's shown anywhere. */
class TestimonialController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        return response()->apiSuccess($request->user()->testimonials()->latest()->get()->map(fn (Testimonial $t) => $this->present($t))->values());
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'content' => ['required', 'string', 'max:500'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
        ]);

        $testimonial = $request->user()->testimonials()->create([...$validated, 'is_approved' => false]);

        return response()->apiSuccess($this->present($testimonial), 'Thank you! It will be reviewed by our team.', 201);
    }

    public function destroy(Request $request, string $testimonial): JsonResponse
    {
        $request->user()->testimonials()->findOrFail($testimonial)->delete();

        return response()->apiSuccess(message: 'Testimonial deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Testimonial $testimonial): array
    {
        return [
            'id' => $testimonial->id,
            'content' => $testimonial->content,
            'rating' => (int) $testimonial->rating,
            'approved' => (bool) $testimonial->is_approved,
            'createdAt' => $testimonial->created_at?->toIso8601String(),
        ];
    }
}
