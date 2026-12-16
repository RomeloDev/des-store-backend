<?php

namespace App\Http\Controllers\API\V1\Staff;

use App\Http\Controllers\Controller;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class InquiryDraftController extends Controller
{
    public function __invoke(Request $request, string $inquiry): JsonResponse
    {
        abort_unless(in_array('inquiries.view', $request->user()->panelPermissions(), true), 403);

        $id = filter_var($inquiry, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 404);

        $record = DB::table('inquiries')
            ->join('products', 'products.id', '=', 'inquiries.product_id')
            ->where('inquiries.id', $id)
            ->first([
                'inquiries.status', 'inquiries.message', 'inquiries.customer_name',
                'inquiries.customer_email', 'inquiries.customer_phone',
                'products.name as product_name', 'products.slug as product_slug',
            ]);

        abort_if($record === null, 404);
        $message = Str::trim($record->message ?? '');
        if ($record->status !== 'new' || $message === '') {
            return response()->json(['message' => 'Only new inquiries with a message can generate a draft.'], 422);
        }

        $url = config('services.n8n.webhook_url');
        $secret = config('services.n8n.webhook_secret');
        if (! is_string($url) || ! filter_var($url, FILTER_VALIDATE_URL)
            || ! in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)
            || ! is_string($secret) || trim($secret) === '' || strpbrk($secret, "\r\n") !== false) {
            return $this->unavailable();
        }

        $message = $this->redactContactDetails($message, [
            $record->customer_name, $record->customer_email, $record->customer_phone,
        ]);

        try {
            $response = Http::acceptJson()
                ->withHeader('X-Webhook-Secret', $secret)
                ->connectTimeout(3)
                ->timeout(30)
                ->withoutRedirecting()
                ->post($url, [
                    'id' => $id,
                    'product_name' => $record->product_name,
                    'product_slug' => $record->product_slug,
                    'status' => $record->status,
                    'message' => $message,
                ]);
        } catch (ConnectionException) {
            return $this->unavailable();
        }

        if (! $response->successful()) {
            return $this->unavailable();
        }

        $draft = $response->object();
        if (! is_object($draft) || ($draft->inquiry_id ?? null) !== $id
            || ! is_string($draft->summary ?? null) || Str::trim($draft->summary) === ''
            || ! is_string($draft->draft_reply ?? null) || Str::trim($draft->draft_reply) === ''
            || ! is_array($draft->staff_notes ?? null)) {
            return $this->unavailable();
        }

        foreach ($draft->staff_notes as $note) {
            if (! is_string($note)) {
                return $this->unavailable();
            }
        }

        return response()->json(['data' => [
            'inquiry_id' => $id,
            'summary' => $draft->summary,
            'draft_reply' => $draft->draft_reply,
            'staff_notes' => $draft->staff_notes,
        ]])->header('Cache-Control', 'private, no-store');
    }

    /** @param list<string|null> $contactDetails */
    private function redactContactDetails(string $message, array $contactDetails): string
    {
        foreach ($contactDetails as $detail) {
            if (filled($detail)) {
                $literal = preg_quote(Str::trim($detail), '/');
                $message = preg_replace('/(?<![\pL\pN])'.$literal.'(?![\pL\pN])/iu', '[redacted]', $message);
            }
        }

        $message = preg_replace('/[\w.%+-]+@[\w.-]+\.[a-z]{2,}/i', '[redacted]', $message);

        return preg_replace_callback(
            '/(?<!\w)(?:\+?[0-9]|\([0-9])(?:[0-9 .()-]*[0-9])(?!\w)/',
            static fn (array $match): string => strlen(preg_replace('/\D/', '', $match[0])) >= 7 ? '[redacted]' : $match[0],
            $message,
        );
    }

    private function unavailable(): JsonResponse
    {
        return response()->json(['message' => 'Could not generate an inquiry draft. Try again later.'], 502)
            ->header('Cache-Control', 'private, no-store');
    }
}
