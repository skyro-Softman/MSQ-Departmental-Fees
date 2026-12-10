<?php

namespace App\Services\Gateway;

use App\Exceptions\GatewayException;

interface GatewayClient
{
    /**
     * Start a hosted checkout.
     *
     * @param  array  $params  email, amount (kobo), currency, reference, callback_url, metadata, split
     * @return array{authorization_url:string, access_code:?string, reference:string}
     *
     * @throws GatewayException
     */
    public function initialize(array $params): array;

    /**
     * Ask the gateway what happened to a reference.
     * status is normalised to: success | failed | pending.
     *
     * @return array{status:string, amount:int, currency:string, reference:string, gateway_id:?int}
     *
     * @throws GatewayException when the gateway cannot be reached or errors
     */
    public function verify(string $reference): array;
}
