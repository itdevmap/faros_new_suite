<?php
namespace App\Services\Sap;
use RuntimeException;
/** Explicit guard: disallow business document writes, even if UI route is misconfigured. */
final class SapReadOnlyPolicy {
 public function assertAllowed(string $method, string $path): void {
  $method = strtoupper(trim($method));
  $clean = parse_url($path, PHP_URL_PATH) ?: $path;
  if ($method === 'GET') return;
  if ($method === 'POST' && preg_match('~/(Login|Logout)$~', $clean)) return;
  throw new RuntimeException('SAP Service Layer business write forbidden: '.$method.' '.$clean);
 }
}
