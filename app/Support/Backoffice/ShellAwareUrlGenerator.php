<?php

namespace App\Support\Backoffice;

use Illuminate\Routing\UrlGenerator;

/**
 * The framework's URL generator, with route names passed through AdminShell::routeName(), so
 * route(), to_route() and redirect()->route() stay inside the admin shell the user is in.
 */
class ShellAwareUrlGenerator extends UrlGenerator
{
    /** Takes over the configured generator's state (routes, request, resolvers, defaults). */
    public static function from(UrlGenerator $generator): self
    {
        $shellAware = new self($generator->routes, $generator->request, $generator->assetRoot);

        foreach (get_object_vars($generator) as $property => $value) {
            // The route URL generator holds the generator it was made for; let this one make its own.
            if ($property !== 'routeGenerator') {
                $shellAware->{$property} = $value;
            }
        }

        return $shellAware;
    }

    public function route($name, $parameters = [], $absolute = true)
    {
        return parent::route(AdminShell::routeName($name), $parameters, $absolute);
    }
}
