<?php

declare(strict_types=1);

namespace Stayio\Http\Controllers;

use Stayio\Core\Controller;
use Stayio\Core\Request;
use Stayio\Core\Response;
use Stayio\Services\CustomerService;

/**
 * Credit customers — the city ledger.
 */
final class CustomerController extends Controller
{
    public function __construct(
        private readonly CustomerService $customers = new CustomerService(),
    ) {
    }

    /** GET /api/customers[?search=&include_inactive=1] */
    public function index(Request $request): Response
    {
        return $this->collection($this->customers->listing(
            $request->input('search'),
            $request->input('include_inactive') === '1'
        ));
    }

    /** GET /api/customers/aging — the collections list. */
    public function aging(Request $request): Response
    {
        return Response::item($this->customers->aging());
    }

    /** GET /api/customers/{id} — profile with statement. */
    public function show(Request $request): Response
    {
        return $this->item($this->customers->detail($this->id($request)));
    }

    /** POST /api/customers */
    public function store(Request $request): Response
    {
        return Response::item(
            $this->customers->save($this->rules($request), null, $this->actorId($request)),
            201
        );
    }

    /** PUT /api/customers/{id} */
    public function update(Request $request): Response
    {
        return $this->item($this->customers->save(
            $this->rules($request),
            $this->id($request),
            $this->actorId($request)
        ));
    }

    /**
     * POST /api/customers/{id}/invoice
     *
     * Body: { amount, description?, folio_id?, event_id?, reference? }
     *
     * With a folio_id this transfers a guest bill onto the account, so the guest
     * checks out at zero and the company is invoiced on terms.
     */
    public function invoice(Request $request): Response
    {
        $input = $this->validate($request, [
            'amount'      => 'required|numeric',
            'description' => 'string',
            'folio_id'    => 'int',
            'event_id'    => 'int',
            'reference'   => 'string',
        ]);

        return Response::item($this->customers->invoice(
            $this->id($request),
            $input,
            $this->actorId($request)
        ), 201);
    }

    /** POST /api/customers/{id}/payment */
    public function payment(Request $request): Response
    {
        $input = $this->validate($request, [
            'amount'    => 'required|numeric',
            'method'    => 'string|in:CASH,BANK_TRANSFER,MOBILE_MONEY,CARD',
            'reference' => 'string',
        ]);

        return Response::item($this->customers->receivePayment(
            $this->id($request),
            $input,
            $this->actorId($request)
        ), 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(Request $request): array
    {
        return $this->validate($request, [
            'name'               => 'required|string',
            'customer_type'      => 'string|in:CORPORATE,TRAVEL_AGENT,NGO,GOVERNMENT,EVENT_CLIENT,INDIVIDUAL',
            'contact_person'     => 'string',
            'email'              => 'string',
            'phone'              => 'string',
            'address'            => 'string',
            'kra_pin'            => 'string',
            'credit_limit'       => 'numeric',
            'payment_terms_days' => 'int',
            'rate_plan_id'       => 'int',
            'discount_percent'   => 'numeric',
            'is_active'          => 'int',
            'notes'              => 'string',
        ]);
    }
}
