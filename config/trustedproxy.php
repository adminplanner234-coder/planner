<?php

return [

    // Servers in front of the tracker that may tell it the visitor's address and that the
    // page was opened over HTTPS. Leave it empty on your own computer. On Vercel it's *,
    // since every visit comes through Vercel (set in Dockerfile.vercel).
    'proxies' => env('TRUSTED_PROXIES'),

];
