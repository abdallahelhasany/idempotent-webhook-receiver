<?php

namespace App\Http\Controllers;

use App\Actions\ReceiveWebhook;
use App\Webhooks\Exceptions\UnknownProvider;
use App\Webhooks\Exceptions\WebhookRejected;
use App\Webhooks\Provider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WebhookController extends Controller
{
    public function __invoke(Request $request, string $provider, ReceiveWebhook $receive): JsonResponse
    {
        try {
            $resolved = Provider::find($provider);
        } catch (UnknownProvider) {
            return response()->json(['error' => 'Unknown provider.'], 404);
        }

        try {
            $result = $receive(
                $resolved,
                $request->getContent(),
                $request->header('X-Webhook-Signature'),
                $request->ip(),
            );
        } catch (WebhookRejected $rejected) {
            return response()->json(['error' => $rejected->getMessage()], $rejected->httpStatus);
        }

        // Duplicates are acknowledged with 200 so the provider stops redelivering.
        return response()->json($result, 200);
    }
}
