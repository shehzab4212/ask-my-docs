<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AskQuestionRequest;
use App\Http\Resources\QuestionResource;
use App\Models\Question;
use App\Services\Answering\QuestionAnswerer;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class QuestionController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return QuestionResource::collection(Question::query()->latest('id')->limit(20)->get());
    }

    public function store(AskQuestionRequest $request, QuestionAnswerer $answerer): QuestionResource
    {
        $question = $answerer->ask($request->validated('question'), $request->documentIds());

        return new QuestionResource($question);
    }
}
