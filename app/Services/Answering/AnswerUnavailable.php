<?php

namespace App\Services\Answering;

use RuntimeException;

/**
 * The answer service could not be reached or refused the request. The message is safe to show users.
 */
class AnswerUnavailable extends RuntimeException {}
