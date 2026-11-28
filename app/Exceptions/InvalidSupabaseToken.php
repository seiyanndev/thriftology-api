<?php

namespace App\Exceptions;

use Exception;

/**
 * The bearer token is missing a valid signature, has expired, or wasn't issued for this project.
 *
 * The auth guard turns this into a 401; the message is for logs, not for the client.
 */
class InvalidSupabaseToken extends Exception {}
