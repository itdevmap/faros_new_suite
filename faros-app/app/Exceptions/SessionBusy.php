<?php
namespace App\Exceptions;

/** Session acquisition failed before loading/authenticating session state. No session ID in message. */
final class SessionBusy extends \RuntimeException {}
