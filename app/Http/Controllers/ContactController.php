<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Contact\ContactService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ContactController extends Controller
{
    public function __construct(
        private readonly ContactService $contactService,
    ) {}

    public function show(Request $request, int $id): JsonResponse
    {
        $contact = $this->contactService->getCounterpartContact(
            $request->user(),
            $id,
        );

        return new JsonResponse(['data' => $contact]);
    }
}
