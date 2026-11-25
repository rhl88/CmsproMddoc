<?php

namespace App\Apps\CmsproMddoc\Tests\Feature;

use App\Apps\CmsproMddoc\Tests\MddocTestCase;

/**
 * 文档结构三级树测试（应用文档注入）
 *
 * 覆盖：分类下二级子目录渲染为分组（groups）、
 * 分组内文档相对路径正确、无二级目录分类保持原结构。
 */
class StructureGroupTest extends MddocTestCase
{
    public function test_category_with_subdirectories_returns_groups(): void
    {
        // 模拟应用注入后的存储结构：应用文档/<应用名>/<文档>.md
        $this->seedDoc('应用文档/演示应用/CmsPro-演示应用-使用指南.md', '# 使用指南');
        $this->seedDoc('应用文档/演示应用/CmsPro-演示应用-扩展指南.md', '# 扩展指南');
        $this->seedDoc('应用文档/另一应用/CmsPro-另一应用-特性清单.md', '# 特性清单');

        $categories = $this->getJson('/api/mddoc/structure')
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->json('data.categories');

        $appDocCategory = null;
        foreach ($categories as $category) {
            if ($category['name'] === '应用文档') {
                $appDocCategory = $category;
                break;
            }
        }

        $this->assertNotNull($appDocCategory, '应存在「应用文档」分类');
        $this->assertEmpty($appDocCategory['files'], '分类下无散文件时 files 应为空数组');

        // 二级子目录渲染为分组
        $groupNames = array_column($appDocCategory['groups'], 'name');
        $this->assertContains('演示应用', $groupNames);
        $this->assertContains('另一应用', $groupNames);

        // 分组内文档相对路径为 分类目录/分组目录/文件名
        $demo = null;
        foreach ($appDocCategory['groups'] as $group) {
            if ($group['name'] === '演示应用') {
                $demo = $group;
            }
        }
        $this->assertNotNull($demo);
        $files = array_column($demo['files'], 'file');
        $this->assertContains('应用文档/演示应用/CmsPro-演示应用-使用指南.md', $files);
        $this->assertContains('应用文档/演示应用/CmsPro-演示应用-扩展指南.md', $files);

        // 文档标题取自 md 首个一级标题
        $this->assertSame('使用指南', $demo['files'][0]['title']);
    }

    public function test_category_without_subdirectories_keeps_flat_structure(): void
    {
        // 回归：无二级子目录的分类结构不受影响
        $this->seedDoc('入门指南/01-快速开始.md', '# 快速开始');

        $categories = $this->getJson('/api/mddoc/structure')
            ->assertOk()
            ->json('data.categories');

        $target = null;
        foreach ($categories as $category) {
            if ($category['name'] === '入门指南') {
                $target = $category;
            }
        }

        $this->assertNotNull($target);
        $this->assertEmpty($target['groups']);
        $this->assertSame(['入门指南/01-快速开始.md'], array_column($target['files'], 'file'));
    }

    public function test_grouped_file_content_readable(): void
    {
        // 分组内文档可通过相对路径正常读取
        $this->seedDoc('应用文档/演示应用/指南.md', '# 分组内容');

        $content = $this->getJson('/api/mddoc/file?path=' . urlencode('应用文档/演示应用/指南.md'))
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->json('data.content');

        $this->assertStringContainsString('# 分组内容', $content);
    }
}
