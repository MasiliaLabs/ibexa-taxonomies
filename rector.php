<?php

declare(strict_types=1);

return Masilia\DevTools\RectorConfig::create(__DIR__, exclude: [
    // Rector turns `extends AbstractExtension` + getFunctions() into #[AsTwigFunction], which needs Twig 3.21 and a TwigBundle that reads
    // the attribute: the package keeps the classic extensions, which work with every Twig that Ibexa 5.0 allows.
    'src/lib/Twig/TaxonomyExtension.php',
    'src/bundle/Twig/LandingExtension.php',
    'src/bundle/Twig/TreeConfigExtension.php',
]);
