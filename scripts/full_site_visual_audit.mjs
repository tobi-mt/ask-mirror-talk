#!/usr/bin/env node
import fs from 'node:fs/promises';
import path from 'node:path';
import process from 'node:process';
import { pathToFileURL } from 'node:url';

const moduleRoot = process.argv[2];
const outputPath = process.argv[3] || '/tmp/mirror-talk-visual-audit.json';
if (!moduleRoot) throw new Error('Playwright module root is required');
const { chromium } = await import(pathToFileURL(path.join(moduleRoot, 'node_modules/playwright-core/index.mjs')));

const origin = 'https://mirrortalkpodcast.com';
const sitemap = await (await fetch(`${origin}/mirror-talk-sitemap/`)).text();
const urls = [...new Set([...sitemap.matchAll(/<loc>(.*?)<\/loc>/g)].map((match) => match[1]))];
const browser = await chromium.launch({
  executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
  headless: true,
  args: ['--no-sandbox', '--disable-dev-shm-usage'],
});

const results = new Array(urls.length);
let cursor = 0;

async function inspect(page, viewport) {
  await page.setViewportSize(viewport);
  await page.waitForTimeout(80);
  return page.evaluate(() => {
    const root = document.documentElement;
    const width = root.clientWidth;
    const offenders = [...document.querySelectorAll('body *')].filter((element) => {
      const style = getComputedStyle(element);
      if (style.position === 'fixed' || style.visibility === 'hidden' || style.display === 'none' || style.opacity === '0' || element.closest('[aria-hidden="true"], .mt-contact-form__trap')) return false;
      const rect = element.getBoundingClientRect();
      if (rect.width <= 2 || rect.height <= 2) return false;
      const scroller = element.parentElement?.closest('[style*="overflow"], [class*="viewport"], [class*="track"], [class*="rail"]');
      if (scroller && ['auto', 'scroll', 'hidden', 'clip'].includes(getComputedStyle(scroller).overflowX)) return false;
      return rect.right > width + 3 || rect.left < -3;
    }).slice(0, 12).map((element) => ({
      tag: element.tagName.toLowerCase(),
      class: typeof element.className === 'string' ? element.className.slice(0, 160) : '',
      text: (element.textContent || '').trim().replace(/\s+/g, ' ').slice(0, 100),
      rect: (() => { const r = element.getBoundingClientRect(); return { left: Math.round(r.left), right: Math.round(r.right), width: Math.round(r.width) }; })(),
    }));
    const brokenImages = [...document.images].filter((image) => image.hasAttribute('src') && image.complete && image.naturalWidth === 0 && image.getClientRects().length > 0).map((image) => image.currentSrc || image.src).slice(0, 20);
    return {
      bodyClass: document.body.className,
      scrollWidth: root.scrollWidth,
      clientWidth: width,
      overflow: root.scrollWidth > width + 3,
      offenders,
      brokenImages,
    };
  });
}

async function worker() {
  const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, reducedMotion: 'reduce' });
  const page = await context.newPage();
  while (true) {
    const index = cursor++;
    if (index >= urls.length) break;
    const url = urls[index];
    const consoleErrors = [];
    const pageErrors = [];
    const failedRequests = [];
    const onConsole = (message) => { if (message.type() === 'error') consoleErrors.push(message.text().slice(0, 500)); };
    const onPageError = (error) => pageErrors.push(String(error).slice(0, 500));
    const onRequestFailed = (request) => {
      const target = request.url();
      const error = request.failure()?.errorText || 'failed';
      if (target.startsWith(origin) && error !== 'net::ERR_ABORTED') failedRequests.push({ url: target, error });
    };
    page.on('console', onConsole); page.on('pageerror', onPageError); page.on('requestfailed', onRequestFailed);
    const started = Date.now();
    try {
      const response = await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 15000 });
      const desktop = await inspect(page, { width: 1440, height: 900 });
      const mobile = await inspect(page, { width: 390, height: 844 });
      results[index] = {
        url,
        finalUrl: page.url(),
        status: response?.status() || 0,
        durationMs: Date.now() - started,
        desktop,
        mobile,
        consoleErrors: [...new Set(consoleErrors)],
        pageErrors: [...new Set(pageErrors)],
        failedRequests: failedRequests.slice(0, 20),
      };
    } catch (error) {
      results[index] = { url, durationMs: Date.now() - started, exception: String(error).slice(0, 700) };
    }
    page.off('console', onConsole); page.off('pageerror', onPageError); page.off('requestfailed', onRequestFailed);
    if ((index + 1) % 100 === 0) process.stderr.write(`rendered ${index + 1}/${urls.length}\n`);
  }
  await context.close();
}

await Promise.all(Array.from({ length: 10 }, () => worker()));
await browser.close();

const anomalies = results.filter((result) => result && (
  result.exception || result.status !== 200 || result.desktop?.overflow || result.mobile?.overflow ||
  result.desktop?.offenders.length || result.mobile?.offenders.length ||
  result.desktop?.brokenImages.length || result.mobile?.brokenImages.length ||
  result.consoleErrors?.length || result.pageErrors?.length || result.failedRequests?.length
));
const templates = new Map();
for (const result of results) {
  const key = (result?.desktop?.bodyClass || 'unclassified')
    .split(/\s+/)
    .filter((name) => !/^(?:postid|page-id|tag-id|category-id|term-id|parent-pageid)-?\d+$/.test(name))
    .sort().join(' ');
  if (!templates.has(key)) templates.set(key, result?.url);
}
const report = {
  generatedAt: new Date().toISOString(),
  urlsInSitemap: urls.length,
  rendered: results.filter(Boolean).length,
  anomalyCount: anomalies.length,
  templateCount: templates.size,
  templateRepresentatives: Object.fromEntries(templates),
  anomalies,
};
await fs.writeFile(outputPath, JSON.stringify(report, null, 2));
console.log(JSON.stringify({
  urlsInSitemap: report.urlsInSitemap,
  rendered: report.rendered,
  anomalyCount: report.anomalyCount,
  templateCount: report.templateCount,
  outputPath,
}, null, 2));
