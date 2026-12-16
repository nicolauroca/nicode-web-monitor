<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;

/** Fixed, offline report renderer. No network, user HTML/CSS, executable script or public cache. */
final class ReportDocument
{
    private const FIELDS = [
        'versions'=>['inventory_observed_at'=>'Inventario observado (UTC)','joomla_current_observation'=>'Joomla observado','php_current_observation'=>'PHP observado'],
        'availability'=>['coverage_percent'=>'Cobertura pública (%)','availability_percent'=>'Disponibilidad durante cobertura (%)','up_seconds'=>'Segundos disponibles','down_seconds'=>'Segundos no disponibles','unknown_seconds'=>'Segundos sin observación'],
        'activity'=>['inventory_checks'=>'Consultas conservadas','successful_inventory_checks'=>'Inventarios recibidos','incident_openings'=>'Aperturas de incidencia'],
        'updates'=>['pending_current_observation'=>'Extensiones pendientes en la última observación'],
        'quality'=>['quality_observed_at'=>'Calidad observada (UTC)','quality_page'=>'Página y ámbito','quality_source'=>'Fuente, dispositivo y medición','quality_performance'=>'Rendimiento de laboratorio (0–100)','quality_cwv'=>'Core Web Vitals de usuarios reales'],
    ];
    public static function columns(array $design):array
    {
        $design=ReportDesign::clean($design);$keys=['site','url','generated_at','period_days'];
        foreach($design['sections'] as $section)$keys=[...$keys,...array_keys(self::FIELDS[$section])];
        return $keys;
    }
    private static function escape(mixed $value): string
    {
        if($value===null||$value==='unknown')return 'Sin datos suficientes';
        if(!is_scalar($value)||strlen((string)$value)>4096)throw new \InvalidArgumentException('Invalid report value');
        return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    }
    public static function html(array $reports,array $design,bool $forPdf=false): string
    {
        $design=ReportDesign::clean($design);
        if(!$reports||count($reports)>100)throw new \InvalidArgumentException('Choose between one and one hundred sites');
        $assets=dirname(__DIR__,2).'/pdf';$escape=self::escape(...);
        $font=static function(string $weight)use($assets,$forPdf):string {
            $path=$assets.'/fonts/Sora-'.$weight.'.ttf';
            return $forPdf?'file:///'.ltrim(str_replace('\\','/',$path),'/'):'data:font/ttf;base64,'.base64_encode(file_get_contents($path));
        };
        $level=ob_get_level();ob_start();
        try { ?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="referrer" content="no-referrer"><meta http-equiv="Content-Security-Policy" content="default-src 'none'; img-src data:; font-src data:; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'"><title><?= $escape($design['title']) ?></title><style>
@font-face{font-family:ReportSora;src:url('<?= $font('Regular') ?>') format('truetype');font-weight:400}
@font-face{font-family:ReportSora;src:url('<?= $font('Semibold') ?>') format('truetype');font-weight:600}
@page{margin:19mm 17mm 22mm}*{box-sizing:border-box}body{font-family:ReportSora,DejaVu Sans,sans-serif;font-size:11px;line-height:1.45;color:#21152d;background:#fff;margin:0}main{max-width:980px;margin:auto}.identity{width:100%;border-bottom:3px solid <?= $design['accent'] ?>;padding-bottom:14px;margin-bottom:22px}.identity td{vertical-align:middle;border:0;padding:0}.identity .client{text-align:right;font-size:11px;color:#62536d}.identity img{max-width:150px;max-height:48px;display:block;margin-bottom:6px}.organization{font-weight:600;font-size:14px}h1{font-size:25px;line-height:1.2;margin:0 0 9px}h2{font-size:18px;line-height:1.3;margin:0 0 5px}h3{font-size:12px;color:<?= $design['accent'] ?>;margin:12px 0 6px}p{margin:7px 0;overflow-wrap:anywhere;word-wrap:break-word}.intro{font-size:11px;margin:12px 0 18px}.period,.url{color:#62536d;font-size:9px}.site{page-break-before:always}.site.first{page-break-before:auto}.site-title{border-bottom:1px solid #e4ddee;padding-bottom:10px;margin-bottom:14px;page-break-inside:avoid}.metrics{width:100%;border-collapse:collapse;table-layout:fixed;margin:0 0 12px}.metrics th,.metrics td{padding:6px 8px;text-align:left;border:1px solid #e4ddee;vertical-align:top;word-wrap:break-word}.metrics th{font-weight:400;width:65%;background:#faf8fc;color:#62536d}.metrics td{font-weight:600;width:35%}.metrics tr{page-break-inside:avoid}.compact .metrics th,.compact .metrics td{padding:5px 8px}.notice{border-left:3px solid <?= $design['accent'] ?>;padding:6px 12px;color:#62536d;font-size:9px;margin-top:18px}.signature{border-top:1px solid #e4ddee;margin-top:18px;padding-top:10px;font-size:8px;color:#62536d}.signature .studio{float:right}footer{margin-top:12px;font-size:8px;color:#62536d}@media screen{body{padding:28px;background:#f5f2fa}main{background:white;padding:28px}.site{margin-top:36px}}@media(max-width:600px){body{padding:8px}main{padding:14px}h1{font-size:22px}.identity .client{max-width:140px}.metrics th{width:60%}.metrics td{width:40%}}@media print{body{padding:0;background:#fff}main{padding:0}.site{margin-top:0}}
</style></head><body class="<?= $design['layout'] ?>"><main><table class="identity"><tr><td><?php if($design['logo']!==''): ?><img src="<?= $escape($design['logo']) ?>" alt="Logotipo"><?php endif; ?><div class="organization"><?= $escape($design['organization']) ?></div></td><td class="client"><?= $escape($design['client']) ?></td></tr></table><h1><?= $escape($design['title']) ?></h1><p class="period">Generado: <?= $escape($reports[0]['generated_at']??'unknown') ?> · Periodo: <?= $escape($reports[0]['period_days']??'unknown') ?> días · <?= count($reports) ?> sitio<?= count($reports)===1?'':'s' ?></p>
<?php if($design['intro']!==''): ?><p class="intro"><?= nl2br($escape($design['intro'])) ?></p><?php endif; ?>
<?php foreach($reports as $index=>$report): ?><section class="site<?= $index===0?' first':'' ?>"><div class="site-title"><h2><?= $escape($report['site']??'unknown') ?></h2><p class="url"><?= $escape($report['url']??'unknown') ?></p></div>
<?php foreach($design['sections'] as $section): ?><h3><?= ReportDesign::SECTIONS[$section] ?></h3><table class="metrics"><?php foreach(self::FIELDS[$section] as $key=>$label): ?><tr><th><?= $label ?></th><td><?= $escape($report[$key]??null) ?></td></tr><?php endforeach; ?></table><?php endforeach; ?>
<p class="notice">Las versiones y pendientes son la última observación, no un historial completo. Disponibilidad calculada solo durante cobertura observada; los intervalos desconocidos no cuentan como éxito. Hasta cien consultas de inventario conservadas por sitio. Este informe no acredita ausencia de vulnerabilidades ni restauración de una copia.</p></section><?php endforeach; ?>
<?php if($design['footer']!==''): ?><footer><?= nl2br($escape($design['footer'])) ?></footer><?php endif; ?><div class="signature">Generado con Nicode Web Monitor · Fechas UTC <span class="studio">Nicode Studio</span></div></main></body></html>
<?php $html=ob_get_clean();if(strlen($html)>4194304)throw new \RuntimeException('Report is too large');return $html;
        }catch(\Throwable $error){while(ob_get_level()>$level)ob_end_clean();throw $error;}
    }
    public static function pdf(array $reports,array $design): string
    {
        return self::renderPdf(self::html($reports,$design,true));
    }
    public static function qualityPdf(array $reports,array $design):string
    {
        return self::renderPdf(QualityDocument::html($reports,$design,true));
    }
    private static function renderPdf(string $html):string
    {
        $assets=realpath(dirname(__DIR__,2).'/pdf');
        if(!$assets)throw new \RuntimeException('PDF renderer unavailable');
        require_once $assets.'/autoload.php';
        $base=realpath(sys_get_temp_dir());if(!$base||!is_writable($base))throw new \RuntimeException('Private PHP temporary directory required');
        $normal=static fn(string $p)=>strtolower(str_replace('\\','/',rtrim($p,'/\\')));
        foreach(array_filter([defined('JPATH_ROOT')?JPATH_ROOT:null,$_SERVER['DOCUMENT_ROOT']??null]) as $webroot){
            $root=realpath($webroot);if($root&&($normal($base)===$normal($root)||str_starts_with($normal($base),$normal($root).'/')))throw new \RuntimeException('PDF temporary storage must be outside the web root');
        }
        $temporary=$base.'/nwm-pdf-'.bin2hex(random_bytes(16));if(!mkdir($temporary,0700))throw new \RuntimeException('Private PDF storage unavailable');
        try {
            $options=new \Nicode\WebMonitor\PdfVendor\Dompdf\Options();
            $options->setIsRemoteEnabled(false);$options->setIsPhpEnabled(false);$options->setIsJavascriptEnabled(false);
            $options->setAllowedProtocols(['file://','data://']);$options->setAllowedRemoteHosts([]);
            $options->setChroot([$assets.'/fonts',$assets.'/vendor/dompdf/dompdf/lib/fonts',$temporary]);
            $options->setTempDir($temporary);$options->setFontDir($temporary);$options->setFontCache($temporary);$options->setLogOutputFile('');
            $options->setImageByteSizeLimit(1048576);$options->setIsFontSubsettingEnabled(true);$options->setDefaultFont('DejaVu Sans');$options->setDefaultMediaType('print');
            $options->setArtifactPathValidation(static function(?string $path,string $option)use($temporary,$normal):bool{
                return $path===''&&$option==='logOutputFile'||is_string($path)&&$normal($path)===$normal($temporary);
            });
            $renderer=new \Nicode\WebMonitor\PdfVendor\Dompdf\Dompdf($options);$renderer->setPaper('A4','portrait');
            $renderer->loadHtml($html,'UTF-8');$renderer->render();
            $canvas=$renderer->getCanvas();$font=$renderer->getFontMetrics()->getFont('DejaVu Sans','normal');
            $canvas->page_text(485,805,'{PAGE_NUM} / {PAGE_COUNT}',$font,8,[0.38,0.33,0.43]);
            $bytes=$renderer->output();if(!str_starts_with($bytes,'%PDF-')||strlen($bytes)>33554432)throw new \RuntimeException('Invalid or oversized PDF');return $bytes;
        } finally {
            // Only our newly created private directory; never traverse links or user paths.
            if(realpath($temporary)&&str_starts_with($normal(realpath($temporary)),$normal($base).'/nwm-pdf-')){
                $files=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($temporary,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::CHILD_FIRST);
                foreach($files as $file){if($file->isDir()&&!$file->isLink())@rmdir($file->getPathname());else @unlink($file->getPathname());}
                @rmdir($temporary);
            }
        }
    }
}
