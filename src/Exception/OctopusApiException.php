<?php

namespace Rt\OctopusAPI\Exception;

use RuntimeException;

/**
 * Thrown when the library is misconfigured, or when the Octopus API returns a response that can't be used
 * (for example a GraphQL error, or a body that isn't valid JSON).
 *
 * Transport-level failures (non-2xx HTTP responses, connection errors) are still raised as Guzzle exceptions.
 *
 * @class OctopusApiException
 * @package Rt\OctopusAPI\Exception
 */
class OctopusApiException extends RuntimeException
{
}
