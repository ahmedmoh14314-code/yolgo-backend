<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\VerifyOtpRequest;
use App\Services\Otp\OtpService;
use App\Services\Otp\OtpVerificationResult;
use App\Support\ApiResponse\ErrorEnvelope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class OtpController extends Controller
{
    public function __construct(
        private readonly OtpService $otpService,
    ) {}

    /**
     * Issue a new OTP for the authenticated user.
     *
     * Phone comes from $request->user()->phone — NEVER from request input.
     * Any phone field in the request body is silently ignored.
     *
     * Response is always 204 No Content. The plaintext code never appears
     * in the response body under any path.
     */
    public function send(Request $request): Response
    {
        $this->otpService->issue($request->user());

        return response()->noContent();
    }

    /**
     * Verify the submitted code against the authenticated user's active OTP.
     * Returns 204 on success, or the appropriate ErrorEnvelope on any
     * rejection. No OTP detail ever appears in an error response.
     */
    public function verify(VerifyOtpRequest $request): Response|JsonResponse
    {
        $result = $this->otpService->verify(
            $request->user(),
            $request->validated('code'),
        );

        return match ($result) {
            OtpVerificationResult::Verified => response()->noContent(),
            OtpVerificationResult::Invalid => ErrorEnvelope::make(
                code: 'otp_invalid',
                message: 'رمز التحقق غير صحيح.',
                status: 422,
            ),
            OtpVerificationResult::Expired => ErrorEnvelope::make(
                code: 'otp_expired',
                message: 'انتهت صلاحية رمز التحقق. اطلب رمزاً جديداً.',
                status: 422,
            ),
            OtpVerificationResult::TooManyAttempts => ErrorEnvelope::make(
                code: 'otp_too_many_attempts',
                message: 'تم تجاوز عدد المحاولات المسموح به. اطلب رمزاً جديداً.',
                status: 422,
            ),
            OtpVerificationResult::NotFound => ErrorEnvelope::make(
                code: 'otp_not_found',
                message: 'لا يوجد رمز تحقق نشط. اطلب رمزاً جديداً.',
                status: 404,
            ),
        };
    }
}
