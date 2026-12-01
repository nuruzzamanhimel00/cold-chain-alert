<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\MailDeliveryFailed;
use App\Http\Controllers\Controller;
use App\Services\MailSettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class TestMailController extends Controller
{
    public function __construct(private MailSettingService $settingService) {}

    /**
     * Send a test email to the signed in owner, and to nobody else.
     *
     * @throws ValidationException
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        try {
            $this->settingService->sendTest($user);
        } catch (MailDeliveryFailed $exception) {
            throw ValidationException::withMessages(['mail' => $exception->getMessage()]);
        }

        // Without a company server the application's mailer may only write to its log.
        $onlyLogged = ! $this->settingService->current()->usesOwnServer() && config('mail.default') === 'log';

        return response()->json([
            'message' => $onlyLogged
                ? 'No mail server is set, so the test email was only written to the application log.'
                : "A test email was sent to {$user->email}.",
        ]);
    }
}
