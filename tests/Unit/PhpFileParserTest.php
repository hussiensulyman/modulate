<?php

declare(strict_types=1);

namespace Tests\Unit;

use Illuminate\Filesystem\Filesystem;
use Modulate\Support\DependencyGraph;
use Modulate\Support\ModuleAnalyzer;
use Modulate\Support\ModuleContext;
use Modulate\Support\PhpFileParser;
use Modulate\Support\ViolationScanner;
use PhpParser\ErrorHandler;
use PhpParser\Parser;
use PhpParser\ParserFactory;
use Tests\TestCase;

class PhpFileParserTest extends TestCase
{
    private Filesystem $files;

    protected function setUp(): void
    {
        parent::setUp();

        $this->files = new Filesystem;
        $this->files->deleteDirectory(app_path('Modules'));
    }

    protected function tearDown(): void
    {
        $this->files->deleteDirectory(app_path('Modules'));

        parent::tearDown();
    }

    public function test_violation_scanner_parses_each_php_file_exactly_once(): void
    {
        $this->files->ensureDirectoryExists(app_path('Modules/Alpha/Contracts'));
        $this->files->ensureDirectoryExists(app_path('Modules/Alpha/Services'));
        $this->files->ensureDirectoryExists(app_path('Modules/Beta/Contracts'));
        $this->files->ensureDirectoryExists(app_path('Modules/Beta/Services'));

        $this->files->put(app_path('Modules/Alpha/Contracts/AlphaGateway.php'), "<?php\nnamespace App\\Modules\\Alpha\\Contracts;\ninterface AlphaGateway {}\n");
        $this->files->put(app_path('Modules/Alpha/Services/AlphaService.php'), "<?php\nnamespace App\\Modules\\Alpha\\Services;\nuse App\\Modules\\Beta\\Contracts\\BetaGateway;\nclass AlphaService { public function __construct(BetaGateway \$beta) {} }\n");
        $this->files->put(app_path('Modules/Beta/Contracts/BetaGateway.php'), "<?php\nnamespace App\\Modules\\Beta\\Contracts;\ninterface BetaGateway {}\n");
        $this->files->put(app_path('Modules/Beta/Services/BetaService.php'), "<?php\nnamespace App\\Modules\\Beta\\Services;\nuse App\\Modules\\Alpha\\Contracts\\AlphaGateway;\nclass BetaService { public function __construct(AlphaGateway \$alpha) {} }\n");

        config()->set('modulate.use_ast', true);
        config()->set('modulate.check_violations', true);
        config()->set('modulate.allowed_dependencies', ['Alpha' => []]);

        $countingParser = new class((new ParserFactory)->createForHostVersion()) implements Parser
        {
            public int $calls = 0;

            public function __construct(private Parser $inner) {}

            public function parse(string $code, ?ErrorHandler $errorHandler = null): ?array
            {
                $this->calls++;

                return $this->inner->parse($code, $errorHandler);
            }

            public function getTokens(): array
            {
                return $this->inner->getTokens();
            }
        };

        $fileParser = new PhpFileParser($countingParser);
        $scanner = new ViolationScanner(ModuleContext::fromConfig(), $fileParser);
        $violations = $scanner->scan();

        $this->assertNotEmpty($violations);
        $this->assertSame(4, $countingParser->calls);
        $this->assertSame(4, $fileParser->parseCount());

        // Passing the same cache into ModuleAnalyzer must perform zero additional parses.
        $analyzer = new ModuleAnalyzer(ModuleContext::fromConfig(), null, $fileParser);
        $this->assertSame([['Alpha', 'Beta', 'Alpha']], $analyzer->detectCircularDependencies());
        $this->assertSame(4, $countingParser->calls);

        // Passing it into DependencyGraph::build() directly also reuses cache.
        DependencyGraph::build(ModuleContext::fromConfig(), true, $fileParser);
        $this->assertSame(4, $countingParser->calls);
    }
}
