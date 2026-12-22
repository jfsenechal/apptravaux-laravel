<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * The user has not typed the password of their mailbox in this session.
 */
final class ImapNotLoggedIn extends RuntimeException {}
