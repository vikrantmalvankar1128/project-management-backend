<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Questionnaire;
use App\Models\QuestionnaireQuestion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class QuestionnaireQuestionController extends Controller
{
    public function store(Request $request, Questionnaire $questionnaire)
    {
        if (!$questionnaire->isOwnedBy(auth()->id())) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validator = $this->validator($request);
        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()], 400);
        }

        $payload = $this->payload($request, $questionnaire);
        if ($payload instanceof \Illuminate\Http\JsonResponse) {
            return $payload;
        }

        $question = $questionnaire->questions()->create($payload);

        return response()->json($question, 201);
    }

    public function update(Request $request, QuestionnaireQuestion $question)
    {
        $questionnaire = $question->questionnaire;
        if (!$questionnaire?->isOwnedBy(auth()->id())) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validator = $this->validator($request, true);
        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()], 400);
        }

        $payload = $this->payload($request, $questionnaire, $question);
        if ($payload instanceof \Illuminate\Http\JsonResponse) {
            return $payload;
        }

        $question->update($payload);

        return response()->json($question->fresh());
    }

    public function destroy(QuestionnaireQuestion $question)
    {
        $questionnaire = $question->questionnaire;
        if (!$questionnaire?->isOwnedBy(auth()->id())) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $question->delete();

        return response()->json(['message' => 'Question deleted successfully']);
    }

    private function validator(Request $request, bool $partial = false)
    {
        $required = $partial ? 'sometimes|required' : 'required';

        return Validator::make($request->all(), [
            'prompt' => "{$required}|string|min:5",
            'type' => 'nullable|in:multiple_choice,short_answer',
            'options' => 'nullable|array',
            'options.*.key' => 'required_with:options|string|max:10',
            'options.*.text' => 'required_with:options|string|max:255',
            'correct_option' => "{$required}|string|max:255",
            'points' => 'nullable|integer|min:1|max:20',
            'sort_order' => 'nullable|integer|min:1',
        ]);
    }

    private function payload(Request $request, Questionnaire $questionnaire, ?QuestionnaireQuestion $question = null): array|\Illuminate\Http\JsonResponse
    {
        $type = $request->input('type', $question?->type ?? 'multiple_choice');
        $options = $request->has('options') ? $request->options : $question?->options;

        if ($type === 'multiple_choice') {
            $options = $options ?: [];
            $keys = collect($options)->pluck('key')->map(fn ($key) => strtoupper((string) $key))->all();
            $correct = strtoupper((string) $request->input('correct_option', $question?->correct_option));

            if (count($keys) < 2 || !in_array($correct, $keys, true)) {
                return response()->json([
                    'message' => 'Multiple choice questions need at least two options and a matching correct option.',
                ], 400);
            }
        }

        return [
            'prompt' => $request->input('prompt', $question?->prompt),
            'type' => $type,
            'options' => $type === 'multiple_choice' ? $options : null,
            'correct_option' => $type === 'multiple_choice'
                ? strtoupper((string) $request->input('correct_option', $question?->correct_option))
                : $request->input('correct_option', $question?->correct_option),
            'points' => $request->input('points', $question?->points ?? 1),
            'sort_order' => $request->input('sort_order', $question?->sort_order ?? ($questionnaire->questions()->count() + 1)),
        ];
    }
}
