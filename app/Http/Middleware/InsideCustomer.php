<?php

namespace App\Http\Middleware;

use App\Models\Party;
use App\Models\Receipt;
use App\Models\SalesDocument;
use App\Support\DocumentLink;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Shows the invoice and payment receipt pages inside a customer's page: remembers the customer, so links and redirects stay there. */
class InsideCustomer
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()->can('customers.view'), 403);

        $party = Party::where('type', 'customer')->where('uid', $request->route('party'))->firstOrFail();

        foreach ($request->route()->parameters() as $document) {
            abort_if(($document instanceof SalesDocument || $document instanceof Receipt) && $document->party_id !== $party->id, 404);
        }

        $request->attributes->set(DocumentLink::CUSTOMER, $party);
        $request->route()->forgetParameter('party'); // the invoice pages don't take a customer

        return $next($request);
    }
}
