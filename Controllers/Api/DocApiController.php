<?php

namespace App\Apps\CmsproMddoc\Controllers\Api;

use App\Apps\CmsproMddoc\Services\BrandService;
use App\Apps\CmsproMddoc\Services\DocService;
use Illuminate\Routing\Controller;
use Illuminate\Http\Request;

class DocApiController extends Controller
{
    protected DocService $docService;

    protected BrandService $brandService;

    public function __construct(DocService $docService, BrandService $brandService)
    {
        $this->docService = $docService;
        $this->brandService = $brandService;
    }

    /**
     * 获取文档目录结构
     */
    public function structure()
    {
        $structure = $this->docService->getStructure();

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => $structure,
        ]);
    }

    /**
     * 获取文件内容
     */
    public function file(Request $request)
    {
        $request->validate([
            'path' => 'required|string',
        ]);

        $path = $request->input('path');
        $content = $this->docService->getFileContent($path);

        if ($content === null) {
            return response()->json([
                'code' => 1,
                'message' => '文件不存在或无法读取',
                'data' => null,
            ], 404);
        }

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => [
                'path' => $path,
                'content' => $content,
            ],
        ]);
    }

    /**
     * 下载或在线查看文档（返回原始 MD 文件）
     *
     * inline=1 时以 text/plain 内联输出，便于浏览器新标签页查看，也便于直接分享给 AI 阅读。
     */
    public function download(Request $request)
    {
        $request->validate([
            'path' => 'required|string',
        ]);

        $path = $request->input('path');
        $content = $this->docService->getFileContent($path);

        if ($content === null) {
            return response()->json([
                'code' => 1,
                'message' => '文件不存在或无法读取',
                'data' => null,
            ], 404);
        }

        $fileName = basename($path);

        if ($request->boolean('inline')) {
            return response($content)
                ->header('Content-Type', 'text/plain; charset=utf-8')
                ->header('Content-Disposition', 'inline; filename="' . $fileName . '"');
        }

        return response($content)
            ->header('Content-Type', 'text/markdown; charset=utf-8')
            ->header('Content-Disposition', 'attachment; filename="' . $fileName . '"');
    }

    /**
     * 输出 Markdown 形式的文档导航目录
     *
     * 每个文档链接指向该文档的原始 Markdown（inline 查看），链接为绝对地址，
     * 可直接把本地址发给 AI，让 AI 顺藤摸瓜查阅全部文档。
     */
    public function navigation()
    {
        $structure = $this->docService->getStructure();

        $lines = ['# 文档导航', ''];

        foreach ($structure['categories'] as $category) {
            $hasFiles = !empty($category['files']);
            $hasGroups = !empty($category['groups']);
            if (!$hasFiles && !$hasGroups) {
                continue;
            }

            $lines[] = '## ' . $category['name'];
            $lines[] = '';

            // 分类直接文件平铺
            foreach ($category['files'] ?? [] as $file) {
                $lines[] = '- ' . $this->navLink($file);
            }

            // 分类下二级分组（如「应用文档」下的各应用）以三级标题输出
            foreach ($category['groups'] ?? [] as $group) {
                if (empty($group['files'])) {
                    continue;
                }

                $lines[] = '### ' . $group['name'];
                $lines[] = '';

                foreach ($group['files'] as $file) {
                    $lines[] = '- ' . $this->navLink($file);
                }

                $lines[] = '';
            }

            $lines[] = '';
        }

        return response(implode("\n", $lines))
            ->header('Content-Type', 'text/plain; charset=utf-8');
    }

    /**
     * 生成指向文档原始 Markdown（inline 查看）的绝对地址链接
     */
    protected function navLink(array $file): string
    {
        $link = url('/api/mddoc/download?' . http_build_query([
            'path' => $file['file'],
            'inline' => 1,
        ]));

        return '[' . $file['name'] . '](' . $link . ')';
    }

    /**
     * 输出上传的品牌图标文件（未上传时 404，前台应回退内置默认图标）
     */
    public function brandIcon()
    {
        $path = $this->brandService->uploadedIconPath();

        if ($path === null) {
            return response()->json([
                'code' => 1,
                'message' => '未上传品牌图标',
                'data' => null,
            ], 404);
        }

        $mimeMap = [
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'svg' => 'image/svg+xml',
            'webp' => 'image/webp',
        ];
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return response()->file($path, [
            'Content-Type' => $mimeMap[$ext] ?? 'application/octet-stream',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
