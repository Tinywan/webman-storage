<?php
/**
 * @desc app.php 描述信息
 *
 * @author Tinywan(ShaoBo Wan)
 * @date 2022/3/10 19:46
 */

return [
    'enable' => true,
    'storage' => [
        'default' => getenv('STORAGE_DEFAULT') ?: 'local', // local：本地 oss：阿里云 cos：腾讯云 qiniu：七牛云 s3：AWS S3
        'single_limit' => 1024 * 1024 * 200, // 单个文件的大小限制，默认200M 1024 * 1024 * 200
        'total_limit' => 1024 * 1024 * 200, // 所有文件的大小限制，默认200M 1024 * 1024 * 200
        'nums' => 10, // 文件数量限制，默认10
        'chunk_size' => 1024 * 1024 * 5, // 分片上传：单个分片的大小限制，默认5M
        'chunk_path' => runtime_path() . '/storage/.chunks', // 分片上传：分片暂存/会话目录（云端适配器必需），默认 {root}/.chunks
        'include' => [], // 被允许的文件类型列表
        'exclude' => [], // 不被允许的文件类型列表
        // 本地对象存储
        'local' => [
            'adapter' => \Tinywan\Storage\Adapter\LocalAdapter::class,
            'root' => public_path() . '/storage',
            'dirname' => function () {
                return date('Ymd');
            },
            'domain' => getenv('STORAGE_LOCAL_DOMAIN') ?: 'http://127.0.0.1:8787',
            // uri 必须与 root 相对 public 目录的路径一致（此处 root 为 public/storage），否则生成的 url 无法访问
            'uri' => '/storage',
            'algo' => 'sha1',
            'chunk_path' => runtime_path() . '/storage/.chunks', // 分片上传：分片临时存储目录
        ],
        // 阿里云对象存储
        'oss' => [
            'adapter' => \Tinywan\Storage\Adapter\OssAdapter::class,
            'accessKeyId' => getenv('OSS_ACCESS_KEY_ID') ?: '',
            'accessKeySecret' => getenv('OSS_ACCESS_KEY_SECRET') ?: '',
            'bucket' => getenv('OSS_BUCKET') ?: '',
            'dirname' => function () {
                return getenv('OSS_DIRNAME') ?: 'storage';
            },
            'domain' => getenv('OSS_DOMAIN') ?: '',
            'endpoint' => getenv('OSS_ENDPOINT') ?: 'oss-cn-hangzhou.aliyuncs.com',
            'algo' => 'sha1',
        ],
        // 腾讯云对象存储
        'cos' => [
            'adapter' => \Tinywan\Storage\Adapter\CosAdapter::class,
            'secretId' => getenv('COS_SECRET_ID') ?: '',
            'secretKey' => getenv('COS_SECRET_KEY') ?: '',
            'bucket' => getenv('COS_BUCKET') ?: '',
            'dirname' => function () {
                return getenv('COS_DIRNAME') ?: 'storage';
            },
            'domain' => getenv('COS_DOMAIN') ?: '',
            'region' => getenv('COS_REGION') ?: 'ap-shanghai',
        ],
        // 七牛云对象存储
        'qiniu' => [
            'adapter' => \Tinywan\Storage\Adapter\QiniuAdapter::class,
            'accessKey' => getenv('QINIU_ACCESS_KEY') ?: '',
            'secretKey' => getenv('QINIU_SECRET_KEY') ?: '',
            'bucket' => getenv('QINIU_BUCKET') ?: '',
            'dirname' => function () {
                return getenv('QINIU_DIRNAME') ?: 'storage';
            },
            'domain' => getenv('QINIU_DOMAIN') ?: '',
        ],
        // aws
        's3' => [
            'adapter' => \Tinywan\Storage\Adapter\S3Adapter::class,
            'key' => getenv('S3_KEY') ?: '',
            'secret' => getenv('S3_SECRET') ?: '',
            'bucket' => getenv('S3_BUCKET') ?: '',
            'dirname' => function () {
                return getenv('S3_DIRNAME') ?: 'storage';
            },
            'domain' => getenv('S3_DOMAIN') ?: '',
            'region' => getenv('S3_REGION') ?: '',
            'version' => 'latest',
            'use_path_style_endpoint' => true,
            'endpoint' => getenv('S3_ENDPOINT') ?: '',
            'acl' => getenv('S3_ACL') ?: 'public-read',
        ],
    ],
];
