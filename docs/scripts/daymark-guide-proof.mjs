import { AxeBuilder } from '@axe-core/playwright';
import assert from 'node:assert/strict';
import { chromium } from 'playwright';
import { startPreview } from './preview-server.mjs';
const { base, stop } = await startPreview(4326);
const browser = await chromium.launch();
try {
  for (const colorScheme of ['light', 'dark']) {
    for (const width of [320,1280]) {
      const context = await browser.newContext({viewport:{width,height:800},colorScheme});
      const page = await context.newPage();
      const response = await page.goto(base+'works-together/');
      assert.equal(response.status(),200);
      const intro = await page.locator('main').innerText();
      assert.match(intro, /Daymark stores Likes in a nonpublic post type/);
      const link = page.getByRole('link',{name:'Daymark settings for classification, archives and microformats'});
      assert.equal(await link.count(),1,'Daymark settings link missing');
      await link.focus();
      await page.keyboard.press('Enter');
      await page.waitForURL(base+'settings/#daymark-marks',{timeout:10000});
      const heading=page.locator('main h2#daymark-marks');
      await heading.waitFor({timeout:5000});
      assert.equal(await heading.innerText(),'Daymark Marks');
      const note = page.getByRole('link',{name:'what happens to existing kinds',exact:true});
      assert.equal(await note.count(),1);
      await note.focus();
      await page.keyboard.press('Enter');
      await page.waitForURL(base+'settings/#what-happens-to-existing-kinds',{timeout:5000});
      await page.locator('main h3#what-happens-to-existing-kinds').waitFor({timeout:5000});
      const text = await page.locator('main').innerText();
      const explanation = await page.locator('main').innerText();
      assert.match(explanation, /check the kind after the first save/);
      assert.match(explanation, /Post Formats can assign a kind before Daymark flags the post/);
      assert.match(explanation, /classification set to none/);
      assert.match(explanation, /[Ee]diting the Mark in Daymark keeps Photo/);
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth), 0);
      console.log('First-save exception verified', width, colorScheme);
      assert.match(text,/unchanged until you save them/);
      assert.match(text,/taxonomy default .*Note/);
      assert.match(text,/even if you chose that kind yourself/);
      assert.match(text,/Reply keeps Reply/);
      const blocks=await page.locator('main pre[data-language="json"] code').allTextContents();
      assert.deepEqual(blocks.map(s=>JSON.parse(s)),[{pkiw_daymark_marks:{archives:'exclude'}},{meta:{_pkiw_mark_archives:'include'}}]);
      assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth),0);
      assert.equal(await page.locator('html').getAttribute('data-theme'),colorScheme);
      await page.evaluate(() => document.fonts.ready);
      for (let pass=1; pass<=3; pass++) {
      const { violations } = await new AxeBuilder({ page }).withRules(['scrollable-region-focusable']).analyze();
      for (const v of violations) for (const node of v.nodes) {
        console.log(JSON.stringify({pass,width,colorScheme,target:node.target,html:node.html,reason:node.failureSummary}));
        if (node.target.length===1) console.log(await page.evaluate(sel=>{
          const el=document.querySelector(sel);
          if (!el) return 'missing';
          return [el.tagName,el.clientWidth,el.scrollWidth,el.clientHeight,el.scrollHeight,getComputedStyle(el).overflow,el.tabIndex];
        },node.target[0]));
      }
      const overflow = await page.locator('main table, main li, main pre').evaluateAll(nodes =>
        nodes.filter(n => n.scrollWidth > n.clientWidth + 1).map(n => n.tagName));
      console.log(width,colorScheme,JSON.stringify(violations.map(v=>[v.id,v.nodes.length])),overflow);
      if (violations.length || overflow.length) process.exitCode = 1;
      }
      console.log('Guide link, anchor and payloads passed',width,colorScheme);
      await context.close();
    }
  }
} finally { await browser.close(); stop(); }
