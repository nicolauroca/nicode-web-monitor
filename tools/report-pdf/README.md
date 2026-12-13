# PDF runtime build inputs

End users install the Central package. No Composer, Python, PHP-Scoper or network
download runs on installation or when generating a report.

Maintainers rebuild the committed `extensions/com_nicodewebmonitor/administrator/pdf`
runtime with PHP, Composer, FontTools from `requirements.txt` and PHP-Scoper 0.19.0.
Run `composer install --no-dev --no-scripts --no-plugins --prefer-dist` in this
directory. The lock fixes every package/source revision; run `composer audit --locked`
before publication. Scripts/plugins are never permitted.

Use the PHP-Scoper PHAR from its official 0.19.0 release. The builder requires
SHA-256 `4260a0fb3e66a5367ecf49e8a40addd5bd79e4717d554a293211e00768649844`.
Then run from the project root:

```text
python tools/build_report_pdf.py --php PHP_EXECUTABLE --scoper PRIVATE_PHP_SCOPER_PHAR
```

For an independent comparison, add `--output PRIVATE_FRESH_DIRECTORY` and compare
all generated file hashes, including provenance.json, with the committed runtime.
The target must not exist. Preserve/review an existing build before replacing it;
the builder deliberately does not delete a populated target. `scoper.inc.php`
isolates dependencies and patches dynamic class names and FontLib namespace
inspection. The source comments/notices identify the modifications. No Composer
loader or dependency globals are exposed to Joomla or other extensions.

Sora static instances use the maintained Studio variable font, at weights 400
and 600, without modifying corporate originals. The font license and upstream
font licenses remain included. The provenance manifest covers canonical LF text
and original binary bytes. The normal application build consumes this committed
runtime and is reproducible with LF or CRLF checkouts.

Run `tests/report_design.php`, native template/schedule tests, real TLS SMTP tests
and browser tests with/without JavaScript. Python report QA needs
`tests/requirements-reports.txt` as well as the existing browser dependencies.
Inspect rendered PDF pages, embedded fonts, accented text and logo output. Test
runtime immutability and collision with a preloaded foreign Dompdf class.
