<?php
declare(strict_types=1);

use Tinywan\Storage\Adapter\CosAdapter;
use Tinywan\Storage\Adapter\LocalAdapter;
use Tinywan\Storage\Adapter\OssAdapter;
use Tinywan\Storage\Adapter\QiniuAdapter;
use Tinywan\Storage\Adapter\S3Adapter;
use Tinywan\Storage\Storage;

test('存储模式常量与允许列表一致', function () {
    expect(Storage::$allowStorage)->toBe([
        Storage::MODE_LOCAL,
        Storage::MODE_OSS,
        Storage::MODE_COS,
        Storage::MODE_QINIU,
        Storage::MODE_S3,
    ]);
});

test('默认磁盘返回本地适配器', function () {
    expect(Storage::disk(null, false))->toBeInstanceOf(LocalAdapter::class);
});

test('按名称返回对应云存储适配器', function (string $disk, string $adapterClass) {
    expect(Storage::disk($disk, false))->toBeInstanceOf($adapterClass);
})->with([
    [Storage::MODE_LOCAL, LocalAdapter::class],
    [Storage::MODE_OSS,   OssAdapter::class],
    [Storage::MODE_COS,   CosAdapter::class],
    [Storage::MODE_QINIU, QiniuAdapter::class],
    [Storage::MODE_S3,    S3Adapter::class],
]);

test('getDefaultStorage 返回默认存储名称', function () {
    expect(Storage::getDefaultStorage())->toBe(Storage::MODE_LOCAL);
});

test('getConfig 可按名称取回存储配置', function () {
    $config = Storage::getConfig(Storage::MODE_LOCAL);

    expect($config)->toBeArray()->toHaveKey('adapter', LocalAdapter::class)->toHaveKey('algo', 'sha1');
});

test('设置 STORAGE_DEFAULT 和 OSS 环境变量后重载配置可切为 OSS 默认适配器', function () {
    $keys = [
        'STORAGE_DEFAULT',
        'OSS_ACCESS_KEY_ID',
        'OSS_ACCESS_KEY_SECRET',
        'OSS_BUCKET',
        'OSS_DIRNAME',
        'OSS_DOMAIN',
        'OSS_ENDPOINT',
    ];
    $backup = [];
    foreach ($keys as $key) {
        $backup[$key] = getenv($key);
    }

    try {
        putenv('STORAGE_DEFAULT=oss');
        putenv('OSS_ACCESS_KEY_ID=fake-id');
        putenv('OSS_ACCESS_KEY_SECRET=fake-secret');
        putenv('OSS_BUCKET=fake-bucket');
        putenv('OSS_DIRNAME=private');
        putenv('OSS_DOMAIN=https://oss.example.test');
        putenv('OSS_ENDPOINT=oss-cn-shanghai.aliyuncs.com');
        \Webman\Config::reload(dirname(__DIR__) . '/src/config');

        expect(Storage::getDefaultStorage())->toBe(Storage::MODE_OSS);
        expect(Storage::disk(null, false))->toBeInstanceOf(OssAdapter::class);
        $oss = Storage::getConfig(Storage::MODE_OSS);
        expect($oss['accessKeyId'])
            ->toBe('fake-id')
            ->and($oss['accessKeySecret'])
            ->toBe('fake-secret')
            ->and($oss['bucket'])
            ->toBe('fake-bucket')
            ->and($oss['domain'])
            ->toBe('https://oss.example.test')
            ->and($oss['endpoint'])
            ->toBe('oss-cn-shanghai.aliyuncs.com')
            ->and($oss['dirname']())
            ->toBe('private');
    } finally {
        foreach ($backup as $key => $value) {
            putenv($value === false ? $key : $key . '=' . $value);
        }
        \Webman\Config::reload(dirname(__DIR__) . '/src/config');
    }
});
