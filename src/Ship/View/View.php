<?php

declare(strict_types=1);

namespace App\Ship\View;

use App\Ship\Paths;
use RuntimeException;
use Smarty\Smarty;

final class View
{
    private const ABSENT_MODIFIED_AT = 0;

    private readonly Smarty $smarty;

    public function __construct(Paths $paths)
    {
        $compileDirectory = $paths->getCompileDirectory();
        if (!is_dir($compileDirectory) && !mkdir($compileDirectory, 0775, true) && !is_dir($compileDirectory)) {
            throw new RuntimeException("cannot create the compile directory $compileDirectory");
        }

        $this->smarty = new Smarty();
        $this->smarty->setTemplateDir($paths->getTemplatesDirectory());
        $this->smarty->setCompileDir($compileDirectory);
        $this->smarty->setEscapeHtml(true);
        $this->smarty->setCaching(Smarty::CACHING_OFF);
        $this->smarty->assign('cssModifiedAt', $this->readCssModifiedAt($paths));
    }

    public function render(string $templateFile, ?Page $page = null): string
    {
        $smartyTemplate = $this->smarty->createTemplate($templateFile);
        if ($page !== null) {
            $smartyTemplate->assign('page', $page);
        }

        return $smartyTemplate->fetch();
    }

    private function readCssModifiedAt(Paths $paths): int
    {
        $cssFile = $paths->getCssFile();
        if (!is_file($cssFile)) {
            return self::ABSENT_MODIFIED_AT;
        }

        return (int)filemtime($cssFile);
    }
}
