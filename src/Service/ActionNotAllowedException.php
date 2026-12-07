<?php

namespace App\Service;

use RuntimeException;

/**
 * Die Aktion ist grundsätzlich nicht erlaubt (z. B. den Converter selbst löschen) – die Oberfläche antwortet mit 403.
 */
final class ActionNotAllowedException extends RuntimeException
{
}
