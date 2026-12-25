<?php
declare(strict_types=1);

use OSS\Core\OssException;
use OSS\OssClient;
use Tinywan\Storage\Adapter\OssAdapter;
use Tinywan\Storage\Exception\StorageException;
use Webman\Http\UploadFile;

function make_stub_oss_client(): OssClient
{
    return new class extends OssClient {
        /** @var array<int, array{0: string, 1: array}> */
        public array $calls = [];

        /** @var mixed */
        public $uploadResponse = ['info' => ['http_code' => 200]];

        /** @var mixed */
        public $putResponse = ['info' => ['http_code' => 200]];

        public ?OssException $throwOnCall = null;

        public string $objectContent = 'binary-content';

        public string $signedUrl = 'https://oss.example.test/private/a.png?Signature=fake';

        public function __construct() {}

        public function uploadFile($bucket, $object, $file, $options = null)
        {
            $this->calls[] = ['uploadFile', [$bucket, $object, $file, $options]];
            if ($this->throwOnCall !== null) {
                throw $this->throwOnCall;
            }

            return $this->uploadResponse;
        }

        public function putObject($bucket, $object, $content, $options = null)
        {
            $this->calls[] = ['putObject', [$bucket, $object, $content, $options]];
            if ($this->throwOnCall !== null) {
                throw $this->throwOnCall;
            }

            return $this->putResponse;
        }

        public function getObject($bucket, $object, $options = null)
        {
            $this->calls[] = ['getObject', [$bucket, $object, $options]];
            if ($this->throwOnCall !== null) {
                throw $this->throwOnCall;
            }

            return $this->objectContent;
        }

        public function signUrl($bucket, $object, $timeout = 60, $method = self::OSS_HTTP_GET, $options = null)
        {
            $this->calls[] = ['signUrl', [$bucket, $object, $timeout, $method, $options]];
            if ($this->throwOnCall !== null) {
                throw $this->throwOnCall;
            }

            return $this->signedUrl;
        }

        public function deleteObject($bucket, $object, $options = null)
        {
            $this->calls[] = ['deleteObject', [$bucket, $object, $options]];
            if ($this->throwOnCall !== null) {
                throw $this->throwOnCall;
            }

            return null;
        }
    };
}

function make_test_oss_adapter(OssClient $client, array $files = []): OssAdapter
{
    return new class(
        [
            '_is_file_upload' => false,
            'accessKeyId' => 'fake-id',
            'accessKeySecret' => 'fake-secret',
            'bucket' => 'fake-bucket',
            'dirname' => 'private',
            'domain' => 'https://oss.example.test',
            'endpoint' => 'oss-cn-hangzhou.aliyuncs.com',
            'algo' => 'sha256',
        ],
        $client,
        $files,
    ) extends OssAdapter {
        private OssClient $stub;

        public function __construct(array $config, OssClient $stub, array $files)
        {
            $this->stub = $stub;
            $this->files = $files;
            parent::__construct($config);
        }

        public function getInstance(): OssClient
        {
            return $this->stub;
        }
    };
}

beforeEach(function (): void {
    $this->tmpFile = tempnam(sys_get_temp_dir(), 'oss_test_') . '.png';
    file_put_contents($this->tmpFile, 'fake-png-content');
});

afterEach(function (): void {
    if (isset($this->tmpFile) && is_file($this->tmpFile)) {
        unlink($this->tmpFile);
    }
});

test('uploadFile 在非 200 或缺失 info 时抛出 StorageException', function ($response) {
    $client = make_stub_oss_client();
    $client->uploadResponse = $response;
    $upload = new UploadFile($this->tmpFile, 'demo.png', 'image/png', UPLOAD_ERR_OK);
    $adapter = make_test_oss_adapter($client, ['file' => $upload]);

    expect($adapter->uploadFile(...))->toThrow(StorageException::class);
})->with([
    'non-200 status' => [['info' => ['http_code' => 500]]],
    'missing info key' => [['body' => 'error']],
]);

test('uploadBase64 在非 200 或缺失 info 时返回 false 并记录错误', function ($response) {
    $client = make_stub_oss_client();
    $client->putResponse = $response;
    $adapter = make_test_oss_adapter($client);

    $ok = $adapter->uploadBase64('data:image/png;base64,' . base64_encode('hello'));

    expect($ok)->toBeFalse();
    expect($adapter->getMessage())->not->toBe('');
})->with([
    'non-200 status' => [['info' => ['http_code' => 403]]],
    'missing info key' => [['body' => 'error']],
]);

test('uploadServerFile 在非 200 或缺失 info 时抛出 StorageException', function ($response) {
    $client = make_stub_oss_client();
    $client->uploadResponse = $response;
    $adapter = make_test_oss_adapter($client);

    expect(fn() => $adapter->uploadServerFile($this->tmpFile))->toThrow(StorageException::class);
})->with([
    'non-200 status' => [['info' => ['http_code' => 502]]],
    'missing info key' => [['body' => 'error']],
]);

test('uploadServerFile 在 HTTP 200 时返回对象路径与哈希信息', function () {
    $client = make_stub_oss_client();
    $adapter = make_test_oss_adapter($client);

    $result = $adapter->uploadServerFile($this->tmpFile);

    expect($result['save_path'])
        ->toStartWith('private/')
        ->toEndWith('.png')
        ->and($result['url'])
        ->toBe('https://oss.example.test/' . $result['save_path'])
        ->and($result['unique_id'])
        ->toBe(hash_file('sha256', $this->tmpFile));
});

test('getObject、signUrl 与 deleteObject 正常透传参数并转换异常', function () {
    $client = make_stub_oss_client();
    $adapter = make_test_oss_adapter($client);

    expect($adapter->getObject('private/a.png', ['range' => '0-5']))
        ->toBe('binary-content')
        ->and($adapter->signUrl('private/a.png', 120))
        ->toBe($client->signedUrl)
        ->and($adapter->deleteObject('private/a.png'))
        ->toBeTrue();

    expect($client->calls)->toBe([
        ['getObject', ['fake-bucket', 'private/a.png', ['range' => '0-5']]],
        ['signUrl', ['fake-bucket', 'private/a.png', 120, OssClient::OSS_HTTP_GET, []]],
        ['deleteObject', ['fake-bucket', 'private/a.png', []]],
    ]);

    $client->throwOnCall = new OssException('simulated failure');

    expect(fn() => $adapter->getObject('private/a.png'))
        ->toThrow(StorageException::class, 'simulated failure')
        ->and(fn() => $adapter->signUrl('private/a.png'))
        ->toThrow(StorageException::class, 'simulated failure')
        ->and(fn() => $adapter->deleteObject('private/a.png'))
        ->toThrow(StorageException::class, 'simulated failure');
});

test('对象键与访问地址固定使用正斜杠且去除多余斜杠', function () {
    $client = make_stub_oss_client();
    $adapter = new class([
        '_is_file_upload' => false,
        'accessKeyId' => 'fake-id',
        'accessKeySecret' => 'fake-secret',
        'bucket' => 'fake-bucket',
        'dirname' => '/private\\2026/',
        'domain' => 'https://oss.example.test/',
        'endpoint' => 'oss-cn-hangzhou.aliyuncs.com',
        'algo' => 'sha256',
    ], $client) extends OssAdapter {
        private OssClient $stub;

        public function __construct(array $config, OssClient $stub)
        {
            $this->stub = $stub;
            parent::__construct($config);
        }

        public function getInstance(): OssClient
        {
            return $this->stub;
        }
    };

    $result = $adapter->uploadServerFile($this->tmpFile);
    $hash = hash_file('sha256', $this->tmpFile);

    expect($result['save_path'])
        ->toBe('private/2026/' . $hash . '.png')
        ->and($result['url'])
        ->toBe('https://oss.example.test/private/2026/' . $hash . '.png');
});

test('uploadBase64 收到非法 Base64 时拒绝上传且不调用 putObject', function () {
    $client = make_stub_oss_client();
    $adapter = make_test_oss_adapter($client);

    expect($adapter->uploadBase64('data:image/png;base64,!!!invalid!!!'))
        ->toBeFalse()
        ->and($adapter->getMessage())
        ->toBe('无效的 Base64 数据')
        ->and($client->calls)
        ->toBe([]);
});
