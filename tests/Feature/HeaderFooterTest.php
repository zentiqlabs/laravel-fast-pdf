<?php

declare(strict_types=1);

use ZentiqLabs\FastPdf\FastPdf as CoreFastPdf;
use ZentiqLabs\FastPdf\Laravel\CorePdfBuilderAdapter;
use ZentiqLabs\FastPdf\Laravel\Facades\FastPdf;
use ZentiqLabs\FastPdf\Laravel\LaravelPdfBuilder;

it('passes header and footer templates through to the core engine', function (): void {
    $core = CoreFastPdf::fake();

    (new LaravelPdfBuilder(new CorePdfBuilderAdapter($core->builder())))
        ->fromHtml('<p>x</p>')
        ->headerHtml('<b>H</b>')
        ->footerHtml('<b>F</b>')
        ->output();

    $options = $core->renderedCalls()[0]['options'];

    expect($options['header_html'])->toBe('<b>H</b>')
        ->and($options['footer_html'])->toBe('<b>F</b>');
});

it('passes page numbers through to the core engine', function (): void {
    $core = CoreFastPdf::fake();

    (new LaravelPdfBuilder(new CorePdfBuilderAdapter($core->builder())))
        ->fromHtml('<p>x</p>')
        ->pageNumbers('{page}/{total}')
        ->output();

    expect($core->renderedCalls()[0]['options']['footer_html'])
        ->toContain('<span class="pageNumber"></span>/<span class="totalPages"></span>');
});

it('supports the new methods on the facade fake', function (): void {
    FastPdf::fake();

    $response = FastPdf::fromHtml('<p>x</p>')
        ->headerHtml('h')
        ->footerHtml('f')
        ->pageNumbers()
        ->download('a.pdf');

    expect($response->getStatusCode())->toBe(200);
});
