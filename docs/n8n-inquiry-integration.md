# n8n vehicle inquiry drafts

Laravel authenticates the panel user, checks `inquiries.view`, and reads the inquiry and product from the database. Only a new inquiry with a non-blank message can generate a draft. The route uses the same inquiry access as the staff list.

Laravel sends one authenticated POST to n8n with a 3-second connection timeout and a 30-second request timeout. It validates the reply before returning a transient draft for staff review. Staff control customer follow-up and status through the existing panel workflow.

## Configuration

Set these in Laravel's local `.env`. Use the published workflow's webhook URL and the secret configured in the n8n webhook's header authentication.

```dotenv
N8N_WEBHOOK_URL=http://localhost:5678/webhook/vehicle-inquiry-draft
N8N_WEBHOOK_SECRET=
```

Use a hostname reachable from the Laravel process. When Laravel runs in a container, `localhost` refers to that container. Use HTTPS outside local development. After editing the values, run `php artisan config:clear --no-interaction` or rebuild the configuration cache if your environment uses one.

## Laravel endpoint

`POST /api/v1/panel/inquiries/{inquiry}/draft`

Use the Sanctum panel session and the `inquiries.view` permission. The request body can be empty. Send `Accept: application/json`. The route allows six attempts per authenticated user per minute.

### Laravel request to n8n

Laravel sets `Accept: application/json`, `Content-Type: application/json`, and `X-Webhook-Secret`. It sends these five fields from the database.

```json
{
  "id": 1,
  "product_name": "Demo Motorcycle",
  "product_slug": "demo-motorcycle",
  "status": "new",
  "message": "Is this motorcycle available?"
}
```

The workflow returns a single JSON object with an integer `inquiry_id`, non-blank `summary` and `draft_reply` strings, and a `staff_notes` array containing strings. An empty notes array is valid.

### Laravel success response

HTTP 200

```json
{
  "data": {
    "inquiry_id": 1,
    "summary": "The shopper asks about motorcycle availability.",
    "draft_reply": "Thank you for your interest. Our staff can help verify availability.",
    "staff_notes": [
      "Verify current vehicle availability."
    ]
  }
}
```

| Status | Meaning |
| --- | --- |
| 401 | Panel session is missing or expired. |
| 403 | The panel user lacks `inquiries.view`. |
| 404 | The inquiry ID is invalid or the inquiry is missing. |
| 419 | The panel session's CSRF token is missing or invalid. |
| 422 | The inquiry must be new and have a non-blank message. |
| 429 | The user reached the draft request limit. Check the `Retry-After` header. |
| 502 | The webhook is unconfigured, unreachable, unsuccessful, or returned an invalid draft. |

## Test locally

Run the focused suite from the Laravel repository.

```powershell
php artisan test --compact --filter=PanelInquiryDraftTest
```

The suite fakes the webhook using Laravel's HTTP client and blocks stray requests. [Laravel HTTP client testing](https://laravel.com/docs/13.x/http-client#testing)

### Postman

1. Start Laravel with `php artisan serve --host=localhost --port=8000 --no-interaction`. Use `http://localhost:8000` consistently for the API and cookie jar. Set `Origin` to the same URL on panel requests. If you override `SANCTUM_STATEFUL_DOMAINS`, include `localhost:8000`.
2. Find a published motorcycle or Bajaj slug in your local catalog. Send a guest `POST /api/v1/storefront/inquiries` with JSON like the example below. Copy `data.id` from the `201` response.
3. In the same Postman cookie jar, send `GET /sanctum/csrf-cookie`. Keep the session and `XSRF-TOKEN` cookies.
4. Send `POST /api/v1/panel/login` with your local staff credentials in the JSON fields `email` and `password`. Set `Content-Type: application/json`, `Accept: application/json`, and `X-XSRF-TOKEN` to the URL-decoded value of the current `XSRF-TOKEN` cookie. Expect `204`.
5. Send `POST /api/v1/panel/inquiries/{id}/draft` with an empty body, `Accept: application/json`, and `X-XSRF-TOKEN` from the current cookie after login. Expect `200` and a matching `data.inquiry_id`. This request invokes the configured n8n workflow.

```json
{
  "product_slug": "replace-with-a-published-vehicle-slug",
  "customer_name": "Demo Shopper",
  "customer_email": "shopper@example.test",
  "message": "Is this motorcycle available?"
}
```

## Known limitations

The response is synchronous and transient. Each accepted call can generate a separate billable draft. A timeout means Laravel stopped waiting and n8n may still be processing the original call.

Laravel excludes the structured contact fields and redacts saved contact values and recognizable email addresses and phone numbers within the message. Free text may still contain other identifying details or obfuscated contact information. Use synthetic inquiries for local checks. Treat the draft as untrusted plain text and let staff verify claims about stock, pricing, and availability.

