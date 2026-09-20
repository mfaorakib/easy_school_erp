<?php

namespace Modules\QuestionBank\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\QuestionBank\Services\LicenseService;

class EnsureFeatureLicensed
{
    public function __construct(private readonly LicenseService $license) {}

    public function handle(Request $request, Closure $next, string $featureKey)
    {
        abort_unless(
            $this->license->isActive($featureKey),
            403,
            'This feature is not active for your school. Please contact support to activate it.'
        );

        return $next($request);
    }
}
