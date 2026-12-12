import assert from 'node:assert/strict';
import { chromium } from 'playwright';
import { startPreview } from './preview-server.mjs';
const { base, stop } = await startPreview(4326);
const browser = await chromium.launch();
try {
  for (const colorScheme of ['light', 'dark']) {
    for (const width of [320,1280]) {
      const page = await browser.newPage({viewport:{width,height:800},colorScheme});
      const response = await page.goto(base+'works-together/');
      assert.equal(response.status(),200);
      const link = page.getByRole('link',{name:'Daymark settings for classification, archives and microformats'});
      assert.equal(await link.count(),1,'Daymark settings link missing');
      await link.focus();
      await page.keyboard.press('Enter');
      await page.waitForURL(base+'settings/#daymark-marks',{timeout:10000});
      const heading=page.locator('main h2#daymark-marks');
      await heading.waitFor({timeout:5000});
      assert.equal(await heading.innerText(),'Daymark Marks');
      const blocks=await page.locator('main pre[data-language="json"] code').allTextContents();
      assert.deepEqual(blocks.map(s=>JSON.parse(s)),[{pkiw_daymark_marks:{archives:'exclude'}},{meta:{_pkiw_mark_archives:'include'}}]);
      assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth),0);
      assert.equal(await page.locator('html').getAttribute('data-theme'),colorScheme);
      console.log('Guide link, anchor and payloads passed',width,colorScheme);
      await page.close();
    }
  }
} finally { await browser.close(); stop(); }
