<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A shipment workflow step that is not allowed right now. The message is
 * written for staff and shown to them as-is.
 */
class WorkflowException extends RuntimeException
{
}
