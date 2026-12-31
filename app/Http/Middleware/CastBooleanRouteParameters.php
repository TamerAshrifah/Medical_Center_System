<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Flags in the URL accept "true" and "false", but PHP turns the string "false" into true when it is
 * passed to a bool parameter, so we turn them into "1" and "0" first.
 */
class CastBooleanRouteParameters
{
    /**
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        foreach ($route->parameters() as $name => $value)
            if (($route->wheres[$name] ?? null) === '0|1|true|false' && in_array($value, ['true', 'false'], true))
                $route->setParameter($name, $value === 'true' ? '1' : '0');

        return $next($request);
    }
}
