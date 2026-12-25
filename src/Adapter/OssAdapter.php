<?php
/**
 * @desc 阿里云OSS适配器
 *
 * @author Tinywan(ShaoBo Wan)
 * @date 2022/3/7 19:54
 */
declare(strict_types=1);

namespace Tinywan\Storage\Adapter;

use OSS\Core\OssException;
use OSS\OssClient;
use Throwable;
use Tinywan\Storage\Exception\StorageException;
use Webman\Http\UploadFile;

class OssAdapter extends AdapterAbstract
{
    /**
     * @var OssClient|null
     */
    protected $instance = null;

    /**
     * @desc: 阿里雲实例
     *
     * @throws OssException
     */
    public function getInstance(): OssClient
    {
        if (is_null($this->instance)) {
            $this->instance = new OssClient(
                $this->config['accessKeyId'],
                $this->config['accessKeySecret'],
                $this->config['endpoint'],
            );
        }

        return $this->instance;
    }

    /**
     * @desc: 方法描述
     *
     * @author Tinywan(ShaoBo Wan)
     */
    public function uploadFile(array $options = []): array
    {
        try {
            $result = [];
            foreach ($this->files as $key => $file) {
                $uniqueId = hash_file($this->algo, $file->getPathname());
                $saveName = $uniqueId . '.' . $file->getUploadExtension();
                $object = $this->buildObjectKey($saveName);
                $temp = [
                    'key' => $key,
                    'origin_name' => $file->getUploadName(),
                    'save_name' => $saveName,
                    'save_path' => $object,
                    'url' => $this->buildObjectUrl($object),
                    'unique_id' => $uniqueId,
                    'size' => $file->getSize(),
                    'mime_type' => $file->getUploadMimeType(),
                    'extension' => $file->getUploadExtension(),
                ];
                $upload = $this->getInstance()->uploadFile(
                    $this->config['bucket'],
                    $object,
                    $file->getPathname(),
                    $options,
                );
                if (200 !== ($upload['info']['http_code'] ?? null)) {
                    throw new StorageException($this->stringifyResult($upload));
                }
                array_push($result, $temp);
            }
        } catch (Throwable|OssException $exception) {
            throw new StorageException($exception->getMessage());
        }

        return $result;
    }

    /**
     * @desc: 上传Base64
     *
     * @return array|bool
     *
     * @author Tinywan(ShaoBo Wan)
     */
    public function uploadBase64(string $base64, string $extension = 'png')
    {
        $parts = explode(',', $base64, 2);
        $binary = base64_decode($parts[1] ?? $parts[0], true);
        if (false === $binary || '' === $binary) {
            return $this->setError(false, '无效的 Base64 数据');
        }
        $uniqueId = date('YmdHis') . uniqid();
        $object = $this->buildObjectKey($uniqueId . '.' . $extension);

        try {
            $result = $this->getInstance()->putObject($this->config['bucket'], $object, $binary);
            if (200 !== ($result['info']['http_code'] ?? null)) {
                return $this->setError(false, $this->stringifyResult($result));
            }
        } catch (OssException $e) {
            return $this->setError(false, $e->getMessage());
        }

        return [
            'save_path' => $object,
            'url' => $this->buildObjectUrl($object),
            'unique_id' => $uniqueId,
            'size' => strlen($binary),
            'extension' => $extension,
        ];
    }

    /**
     * @desc: 上传服务端文件
     *
     * @throws OssException
     *
     * @author Tinywan(ShaoBo Wan)
     */
    public function uploadServerFile(string $file_path): array
    {
        $file = new \SplFileInfo($file_path);
        if (!$file->isFile()) {
            throw new StorageException('不是一个有效的文件');
        }

        $uniqueId = hash_file($this->algo, $file->getPathname());
        $object = $this->buildObjectKey($uniqueId . '.' . $file->getExtension());

        $result = [
            'origin_name' => $file->getRealPath(),
            'save_path' => $object,
            'url' => $this->buildObjectUrl($object),
            'unique_id' => $uniqueId,
            'size' => $file->getSize(),
            'extension' => $file->getExtension(),
        ];
        $upload = $this->getInstance()->uploadFile($this->config['bucket'], $object, $file->getRealPath());
        if (200 !== ($upload['info']['http_code'] ?? null)) {
            throw new StorageException($this->stringifyResult($upload));
        }

        return $result;
    }

    /**
     * @desc: 读取私有对象内容
     *
     * @throws StorageException
     */
    public function getObject(string $object, array $options = []): string
    {
        try {
            return (string) $this->getInstance()->getObject($this->config['bucket'], $object, $options);
        } catch (Throwable|OssException $exception) {
            throw new StorageException($exception->getMessage());
        }
    }

    /**
     * @desc: 生成私有对象临时签名地址
     *
     * @throws StorageException
     */
    public function signUrl(
        string $object,
        int $timeout = 60,
        string $method = OssClient::OSS_HTTP_GET,
        array $options = [],
    ): string {
        try {
            return (string) $this->getInstance()->signUrl(
                $this->config['bucket'],
                $object,
                $timeout,
                $method,
                $options,
            );
        } catch (Throwable|OssException $exception) {
            throw new StorageException($exception->getMessage());
        }
    }

    /**
     * @desc: 删除对象
     *
     * @throws StorageException
     */
    public function deleteObject(string $object, array $options = []): bool
    {
        try {
            $this->getInstance()->deleteObject($this->config['bucket'], $object, $options);
        } catch (Throwable|OssException $exception) {
            throw new StorageException($exception->getMessage());
        }

        return true;
    }

    /**
     * @desc: 将上游返回结果安全序列化为错误消息字符串
     *
     * @param mixed $result
     */
    protected function stringifyResult($result): string
    {
        return is_array($result) ? (string) json_encode($result, JSON_UNESCAPED_UNICODE) : (string) $result;
    }

    /**
     * @desc: 上传文件分片（原生 multipart），首次上传自动初始化会话，uploadId/ETag 记录于本地会话文件
     */
    public function uploadChunk(
        UploadFile $file,
        string $file_id,
        int $chunk_index,
        string $chunk_md5,
        array $options = [],
    ): array {
        $actualMd5 = $this->assertChunkUploadable($file, $file_id, $chunk_index, $chunk_md5);

        try {
            $session = $this->loadSession($file_id);
            if (empty($session['upload_id'])) {
                $object = $this->buildObjectKey($file_id);
                $session = [
                    'upload_id' => (string) $this->getInstance()->initiateMultipartUpload(
                        $this->config['bucket'],
                        $object,
                    ),
                    'object' => $object,
                    'parts' => [],
                ];
            }
            $etag = (string) $this->getInstance()->uploadPart(
                $this->config['bucket'],
                $session['object'],
                $session['upload_id'],
                [
                    OssClient::OSS_FILE_UPLOAD => $file->getPathname(),
                    OssClient::OSS_PART_NUM => $chunk_index + 1,
                ],
            );
            $session = $this->withSessionPart($session, $chunk_index, [
                'etag' => $etag,
                'md5' => $actualMd5,
                'size' => $this->getSize($file),
            ]);
            $this->saveSession($file_id, $session);
        } catch (Throwable|OssException $exception) {
            throw new StorageException($exception->getMessage());
        }

        return [
            'file_id' => $file_id,
            'chunk_index' => $chunk_index,
            'save_name' => $this->chunkPartName($chunk_index),
            'save_path' => $session['object'],
            'size' => $this->getSize($file),
            'md5' => $actualMd5,
        ];
    }

    /**
     * @desc: 查询分片上传进度，用于断点续传
     */
    public function chunkProgress(string $file_id, int $total_chunks): array
    {
        return $this->sessionChunkProgress($file_id, $total_chunks);
    }

    /**
     * @desc: 合并全部分片（completeMultipartUpload），随后 copy 改名为最终对象并删除临时对象
     */
    public function mergeChunk(string $file_id, int $total_chunks, string $file_name, array $options = []): array
    {
        $this->assertValidFileId($file_id);
        if ($total_chunks <= 0) {
            throw new StorageException('分片总数不合法：' . $total_chunks);
        }
        if (!$this->allowedExtension($file_name)) {
            throw new StorageException($file_name . '，文件扩展名不合法');
        }
        $session = $this->loadSession($file_id);
        $parts = $session['parts'] ?? [];
        $missing = $this->missingSessionParts($parts, $total_chunks);
        if ($missing) {
            throw new StorageException('缺少分片：' . implode(',', $missing));
        }
        if (empty($session['upload_id']) || empty($session['object'])) {
            throw new StorageException('分片会话不存在或已损坏');
        }
        $lock = $this->acquireMergeLock($file_id);

        try {
            $listParts = [];
            $size = 0;
            for ($i = 0; $i < $total_chunks; $i++) {
                $listParts[] = ['PartNumber' => $i + 1, 'ETag' => (string) $parts[$i]['etag']];
                $size += (int) ($parts[$i]['size'] ?? 0);
            }

            try {
                $this->getInstance()->completeMultipartUpload(
                    $this->config['bucket'],
                    $session['object'],
                    $session['upload_id'],
                    $listParts,
                );
                [$saveName, $extension, $uniqueId] = $this->chunkFinalName($file_id, $file_name, $options);
                $finalObject = $this->buildObjectKey($saveName);
                $this->getInstance()->copyObject(
                    $this->config['bucket'],
                    $session['object'],
                    $this->config['bucket'],
                    $finalObject,
                );
                $this->getInstance()->deleteObject($this->config['bucket'], $session['object']);
                $this->removeDir($this->chunkDir($file_id));
            } catch (Throwable|OssException $exception) {
                throw new StorageException($exception->getMessage());
            }

            return [
                'origin_name' => $file_name,
                'save_name' => $saveName,
                'save_path' => $finalObject,
                'url' => $this->buildObjectUrl($finalObject),
                'unique_id' => $uniqueId,
                'size' => $size,
                'mime_type' => (string) ($options['mime_type'] ?? 'application/octet-stream'),
                'extension' => $extension,
            ];
        } finally {
            $this->releaseMergeLock($lock);
        }
    }

    /**
     * @desc: 拼接规范化的 OSS 对象键（固定使用正斜杠，去除首尾多余分隔符）
     */
    protected function buildObjectKey(string $name): string
    {
        $dirname = str_replace('\\', '/', (string) ($this->config['dirname'] ?? ''));
        $dirname = trim((string) preg_replace('#/+#', '/', $dirname), '/');
        $name = ltrim(str_replace('\\', '/', $name), '/');

        return '' === $dirname ? $name : $dirname . '/' . $name;
    }

    /**
     * @desc: 拼接规范化的 OSS 访问地址
     */
    protected function buildObjectUrl(string $object): string
    {
        return rtrim((string) ($this->config['domain'] ?? ''), '/') . '/' . ltrim($object, '/');
    }
}
