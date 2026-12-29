# Gotenberg 9

The builders speak to both Gotenberg 8 and Gotenberg 9. Their methods and their configuration are the same: when the
`version` of the bundle is 9 or higher, each request is converted just before it is sent. The requests sent to
Gotenberg 8 do not change.

```yaml
# config/packages/sensiolabs_gotenberg.yaml

sensiolabs_gotenberg:
    version: '9.18.0'
```

> [!WARNING]
> Gotenberg 9 answers `400 Bad Request` to the fields it does not know. Set the `version` and upgrade the Docker image
> together.

See the [Gotenberg upgrade guide](https://gotenberg.dev/docs/getting-started/upgrade) for the flags and the environment
variables of the Docker image.

## What is converted

* The PDF engines builders (merge, split, flatten, optimize, convert, encrypt, embed, rotate, Factur-X) all call
  `/forms/pdf/pipe`, with the operations to apply in the `stages` field.
* The same operations on the Chromium and LibreOffice builders are sent in `stages` too.
* The Chromium and LibreOffice fields Gotenberg 9 renamed, such as `nativePageRanges`, are sent under their new name.
* Merging and splitting start with a `decrypt` stage: as with Gotenberg 8, a PDF that opens without a password but
  restricts its modification is accepted, and the result has no restriction.
* `firstPageOnLeft()`, which LibreOffice ignores, `nativePdfFormats()` and `facturxVersion()` have no counterpart: they
  are not sent.

## What is not available

A `VersionCompatibilityException` is thrown, rather than sending a request with a different result, for:

* the stamps and the watermarks. The native watermark of the LibreOffice builder (`watermarkText()`) is still available;
* any metadata other than `Title`, `Author`, `Subject`, `Keywords`, `Creator`, `Producer`, `CreationDate` and `ModDate`;
* the bookmarks by filename on the merge builder;
* the `field` option of `downloadFrom()`;
* a Factur-X document in another format than PDF/A-3b;
* a webhook without an events URL (`webhookEventsUrl()`). Gotenberg 9 also reports the errors to that URL: an error URL
  is not sent, and a warning is logged.

## What differs in the result

* Merging and splitting keep the bookmarks of the files, whether `autoIndexBookmarks()` is called or not.
* `CreationDate` and `ModDate` accept any date PHP understands, sent in the format of the PDF specification.
* PDF/UA requires a title and a language. The title comes from the `Title` metadata, the language must be set in the
  document itself, such as `<html lang="en">`.
* The conformance level of a Factur-X document must match the one its XML declares.
