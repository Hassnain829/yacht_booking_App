<?php

namespace App\Http\Controllers;

use App\Http\Requests\ContactRequest;
use App\Services\ContactService;
use Illuminate\Http\Response;

/** The contact form (POST /contact, PLAN 9.1): stored + emailed by ContactService; a bot hears the same answer. */
class ContactController extends Controller
{
    public function store(ContactRequest $request, ContactService $contacts): Response
    {
        $contacts->receive($request->fields(), $request->isBot(), $request->ip(), $request->userAgent(), parse_url((string) $request->headers->get('referer'), PHP_URL_PATH) ?: null);

        return response()->noContent();
    }
}
