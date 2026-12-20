<?php

declare(strict_types=1);

namespace App\Ship\View;

use App\Ship\Http\UrlGenerator;
use App\Ship\Paths;
use InvalidArgumentException;
use RuntimeException;
use Smarty\Smarty;

final class View
{
    private const ABSENT_MODIFIED_AT = 0;

    private readonly Smarty $smarty;

    public function __construct(Paths $paths, UrlGenerator $urls)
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
        $this->registerUrlFunctions($urls);
        $this->registerJsonLdFunction();
    }

    public function render(string $templateFile, ?Page $page = null): string
    {
        $smartyTemplate = $this->smarty->createTemplate($templateFile);
        if ($page !== null) {
            $smartyTemplate->assign('page', $page);
        }

        return $smartyTemplate->fetch();
    }

    private function registerUrlFunctions(UrlGenerator $urls): void
    {
        $this->smarty->registerPlugin(
            Smarty::PLUGIN_FUNCTION,
            'home_url',
            static fn(): string => $urls->buildHomeUrl(),
        );
        $this->smarty->registerPlugin(
            Smarty::PLUGIN_FUNCTION,
            'article_url',
            static fn(array $params): string => $urls->buildArticleUrl((string)self::requireParam($params, 'article_url', 'slug')),
        );
        $this->smarty->registerPlugin(
            Smarty::PLUGIN_FUNCTION,
            'category_url',
            static fn(array $params): string => $urls->buildCategoryUrl((string)self::requireParam($params, 'category_url', 'slug')),
        );
    }

    private function registerJsonLdFunction(): void
    {
        $this->smarty->registerPlugin(
            Smarty::PLUGIN_FUNCTION,
            'json_ld',
            static fn(array $params): string => self::renderJsonLd(self::requireParam($params, 'json_ld', 'schema')),
        );
    }

    private static function renderJsonLd(?JsonLd $schema): string
    {
        if ($schema === null) {
            return '';
        }

        $json = json_encode(
            $schema->getJsonLdData(),
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        );

        return '<script type="application/ld+json">' . $json . '</script>';
    }

    /**
     * @param array<string, mixed> $params
     * @param string $function
     * @param string $name
     * @return mixed
     */
    private static function requireParam(array $params, string $function, string $name): mixed
    {
        if (!array_key_exists($name, $params)) {
            throw new InvalidArgumentException("$function requires the $name parameter");
        }

        return $params[$name];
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
