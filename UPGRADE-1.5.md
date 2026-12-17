# UPGRADE FROM 1.4.0 to 1.5.0

## Breaking changes

* `Sensiolabs\GotenbergBundle\GotenbergPdfInterface` new method `optimize` added
* `Sensiolabs\GotenbergBundle\GotenbergPdfInterface` new method `facturX` added

## Deprecations

Nothing changes at runtime: every deprecated method keeps its previous behaviour and the payload
sent to Gotenberg is unchanged. All of them will be removed in 2.0.

* `stampSource()`, `stampExpression()`, `stampPages()`, `stampOptions()` and `stampFile()` are deprecated, use
  `addStampText()`, `addStampImage()` or `addStampPdf()` instead. They cannot be combined with the new methods
  on the same builder.
* `watermarkSource()`, `watermarkExpression()`, `watermarkPages()`, `watermarkOptions()` and `watermarkFile()` are
  deprecated, use `addWatermarkText()`, `addWatermarkImage()` or `addWatermarkPdf()` instead. They cannot be combined
  with the new methods on the same builder.
* The `stamp_*` and `watermark_*` builder configuration keys should be replaced by the `stamps` and `watermarks` lists.
  They cannot be combined on the same builder.

  ```diff
  - ->stampSource(StampSource::Text)
  - ->stampExpression('APPROVED')
  - ->stampPages('1-3')
  + ->addStampText('APPROVED', pages: '1-3')
  ```

  ```diff
    stamp:
  -     stamp_source: image
  -     stamp_expression: logo.png
  -     stamp_file: logo.png
  +     stamps:
  +         - { source: image, file: logo.png }
  ```

* `Sensiolabs\GotenbergBundle\Builder\Behaviors\Chromium\ContentTrait` is deprecated. The Chromium
  PDF and screenshot routes do not read the same body parts, so each family now has its own trait:
  `Chromium\PdfContentTrait` (`content*()`, `header*()` and `footer*()`, a drop-in replacement) and
  `Chromium\ScreenshotContentTrait` (same surface, `header*()` and `footer*()` deprecated there).
  Builders relying on `ChromiumPdfTrait` or `ChromiumScreenshotTrait` have nothing to do.

  ```diff
  -use Sensiolabs\GotenbergBundle\Builder\Behaviors\Chromium\ContentTrait;
  +use Sensiolabs\GotenbergBundle\Builder\Behaviors\Chromium\PdfContentTrait;

   final class MyBuilder extends AbstractBuilder
   {
  -    use ContentTrait;
  +    use PdfContentTrait;
   }
  ```

* `header()`, `headerRaw()`, `headerFile()`, `footer()`, `footerRaw()` and `footerFile()` are
  deprecated on `HtmlScreenshotBuilder`, `MarkdownScreenshotBuilder` and `UrlScreenshotBuilder`:
  Gotenberg reads neither `header.html` nor `footer.html` on the screenshot routes, both parts are
  sent and ignored. Remove the calls, the rendering is unchanged.

* The `header` and `footer` keys of the `default_options.screenshot.*` configuration are deprecated
  for the same reason. They are still accepted and, since they end up calling the methods above,
  they trigger the same deprecation when the builder is instantiated.

  ```diff
   sensiolabs_gotenberg:
       default_options:
           screenshot:
               html:
  -                header:
  -                    template: 'header.html.twig'
  ```

* `content()`, `contentRaw()` and `contentFile()` are deprecated on `UrlPdfBuilder` and
  `UrlScreenshotBuilder`: both routes take their body from the URL, so `index.html` is sent and
  ignored. Use `url()` or `route()` instead.

  ```diff
   $gotenberg->pdf()->url()
  -    ->contentRaw('<h1>Hello</h1>')
       ->url('https://example.com')
       ->generate()
   ;
  ```

## Bug Fixes

* `GotenbergFileResult::stream()` no longer forwards hop-by-hop headers from the Gotenberg response:
  `Keep-Alive`, `Proxy-Authenticate`, `Proxy-Authorization`, `Proxy-Connection`, `TE`, `Trailer` and
  `Upgrade` are now dropped, on top of `Connection`, `Transfer-Encoding`, `Content-Encoding` and
  `Content-Length` (already dropped since 1.3.1). Any header named in the `Connection` value is dropped
  as well. If you relied on one of them reaching the browser, read it from `getHeaders()` and set it
  on the `StreamedResponse` yourself.

  ```diff
    $response = $result->stream();
  + $response->headers->set('X-Foo', $result->getHeaders()['x-foo'][0]);
  ```

* `ClientException` now carries Gotenberg's explanation: when Gotenberg answers with an error and a
  `text/plain` body, the body is appended to the HttpClient message, up to 4096 bytes. The code and the
  previous exception are unchanged. Gotenberg may quote submitted values in that body (an invalid
  `cookies` or `extraHttpHeaders` field is echoed in full), so do not display this message to end users.

  ```diff
  - HTTP/1.1 409 Conflict returned for "http://gotenberg:3000/forms/chromium/convert/url".
  + HTTP/1.1 409 Conflict returned for "http://gotenberg:3000/forms/chromium/convert/url": Invalid HTTP status code from the main page: 404: Not Found
  ```

* When Gotenberg cannot be reached, a `GotenbergFileResult` now throws the `ClientException` only. The raw `TransportException` that HttpClient threw again when the result was destroyed is gone. It used to escape after the `ClientException` had been caught, or to replace it when the result was destroyed while the exception was still propagating: a chained `generate()->process()` or `generate()->stream()`, and `generate()` itself in debug mode. The transport error is still available through `getPrevious()`. If you caught `TransportExceptionInterface` because of this, catch `ClientException` as well, not instead: a transfer that breaks after the response has started is still thrown as a `TransportExceptionInterface`.

  ```diff
    try {
        return $builder->generate()->process();
  - } catch (TransportExceptionInterface $e) {
  + } catch (ClientException|TransportExceptionInterface $e) {
        // ...
    }
  ```

* In debug mode, `generate()` no longer throws when Gotenberg cannot be reached. The `ClientException`
  now comes from `process()` or `stream()`, as without debug. The profiler shows no size and no file
  name for this request.

* After a `GotenbergFileResult` throws a `ClientException`, each later call on it throws the same
  `ClientException` again. Before, the next call failed with an `Error` or returned values of the
  failed response.

## Dependency Changes

* Added `symfony/deprecation-contracts` to trigger the deprecations above.
