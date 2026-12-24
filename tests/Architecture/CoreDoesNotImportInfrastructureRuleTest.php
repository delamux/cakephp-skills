<?php
declare(strict_types=1);

namespace CakeKit\Test\Architecture;

use App\Test\TestCase\ArchitectureTest;
use CakeKit\Test\Support\TempProject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CoreDoesNotImportInfrastructureRuleTest extends TestCase
{
    private const RULE = 'core-does-not-import-infrastructure';

    protected function tearDown(): void
    {
        TempProject::cleanup();
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function leakProvider(): array
    {
        return [
            'UseCase imports an adapter' => [
                'src/UseCase/Images/UploadImage.php',
                "use App\\Infrastructure\\S3\\S3ImageUploadAdapter;\n",
                'App\\Infrastructure\\S3\\S3ImageUploadAdapter',
            ],
            'UseCase imports the AWS SDK' => ['src/UseCase/Images/UploadImage.php', "use Aws\\S3\\S3Client;\n", 'Aws\\S3\\S3Client'],
            'UseCase type-hints Stripe' => [
                'src/UseCase/Billing/Charge.php',
                "function f(\\Stripe\\StripeClient \$c) {}\n",
                'Stripe\\StripeClient',
            ],
            'UseCase uses Cake HTTP client' => ['src/UseCase/Feeds/Import.php', "use Cake\\Http\\Client;\n", 'Cake\\Http\\Client'],
            'Port leaks a vendor type' => [
                'src/UseCase/Port/ImageUploadPort.php',
                "use Aws\\Result;\n",
                'Aws\\Result',
            ],
            'Domain imports Guzzle' => ['src/Domain/Rates/Converter.php', "use GuzzleHttp\\Client;\n", 'GuzzleHttp\\Client'],
        ];
    }

    #[DataProvider('leakProvider')]
    public function testFlags(string $file, string $code, string $name): void
    {
        $root = TempProject::create([$file => "<?php\nnamespace App\\X;\n" . $code]);

        $v = ArchitectureTest::findViolations(self::RULE, $root);

        self::assertCount(1, $v);
        self::assertSame(self::RULE, $v[0]['rule']);
        self::assertSame($file, $v[0]['file']);
        self::assertSame(3, $v[0]['line']);
        self::assertStringContainsString($name, $v[0]['message']);
        self::assertStringContainsString('src/UseCase/Port', $v[0]['message']);
    }

    public function testUseCaseDependingOnAPortIsClean(): void
    {
        $root = TempProject::create([
            'src/UseCase/Port/ImageUploadPort.php' => <<<'PHP'
<?php
namespace App\UseCase\Port;

interface ImageUploadPort
{
    public function upload(string $localPath, string $contentType): string;
}
PHP,
            'src/UseCase/Users/ChangeAvatar.php' => <<<'PHP'
<?php
namespace App\UseCase\Users;

use App\Model\Table\UsersTable;
use App\UseCase\Port\ImageUploadPort;
use Cake\Http\Exception\NotFoundException;

final class ChangeAvatar
{
    // 'Aws\S3\S3Client' in a string and App\Infrastructure in a comment are ignored
    public function __construct(private UsersTable $users, private ImageUploadPort $images)
    {
    }
}
PHP,
        ]);

        self::assertSame([], ArchitectureTest::findViolations(self::RULE, $root));
    }

    public function testInfrastructureMayUseTheSdk(): void
    {
        $root = TempProject::create([
            'src/Infrastructure/S3/S3ImageUploadAdapter.php' => "<?php\nuse Aws\\S3\\S3Client;\n",
        ]);

        self::assertSame([], ArchitectureTest::findViolations(self::RULE, $root));
    }

    public function testNamespacePrefixMustMatchASegment(): void
    {
        $root = TempProject::create([
            'src/UseCase/A.php' => "<?php\nuse AwsomeLib\\Thing;\nuse App\\InfrastructureNotes\\Note;\n",
        ]);

        self::assertSame([], ArchitectureTest::findViolations(self::RULE, $root));
    }

    public function testAllowedFilesAreSkipped(): void
    {
        $root = TempProject::create(['src/UseCase/Legacy.php' => "<?php\nuse Aws\\S3\\S3Client;\n"]);

        $v = ArchitectureTest::findViolations(self::RULE, $root, ['src/UseCase/Legacy.php' => 'Legacy (TICKET-1)']);

        self::assertSame([], $v);
    }

    public function testMissingCoreDirsReturnEmpty(): void
    {
        self::assertSame([], ArchitectureTest::findViolations(self::RULE, TempProject::create([])));
    }
}
