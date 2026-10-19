<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Message\StoreMessageRequest;
use App\Http\Resources\MessageResource;
use App\Services\Message\MessageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class MessageController extends Controller
{
    public function __construct(
        private readonly MessageService $messageService,
    ) {}

    public function store(StoreMessageRequest $request, int $seatRequestId): JsonResponse
    {
        $message = $this->messageService->send(
            $request->user(),
            $seatRequestId,
            $request->validated()['body'],
        );

        return MessageResource::make($message)->response()->setStatusCode(201);
    }

    public function index(Request $request, int $seatRequestId): AnonymousResourceCollection
    {
        $messages = $this->messageService->list($request->user(), $seatRequestId);

        return MessageResource::collection($messages);
    }
}
