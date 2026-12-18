<?php

namespace App\Services;

use RuntimeException;

/** The whole archive is refused (never partly extracted). The message is Persian, safe to show to the admin. */
class ThemeZipException extends RuntimeException {}
