<?php

declare(strict_types=1);

namespace Aenzenith\LucaEFatura\Exceptions;

/**
 * The service answered Result=Success, but a member the package has to
 * decide on is missing or malformed. Thrown instead of guessing.
 */
final class UnreadableResponseException extends LucaException {}
