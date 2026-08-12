# Verify Favicon SPA Head-Merge Hypothesis

Date: 2026-08-11

Scope respected: read-only only. No application code, vendor code, or config was changed. No commits or pushes were made.

## 1. Task 1 findings — verbatim code quote + interpretation

### Function names involved in `wire:navigate` head handling

The relevant Livewire navigate functions in [vendor/livewire/livewire/dist/livewire.js](/home/user/myproject/vendor/livewire/livewire/dist/livewire.js) are:

- `performFetch(uri, callback)` — sends the navigate request with `X-Livewire-Navigate`
- `swapCurrentPageWithNewHtml(html, andThen)` — parses the returned HTML and calls `mergeNewHead(newHead)`
- `mergeNewHead(newHead)` — performs the actual `<head>` merge
- `isTracked(el)` — checks whether an element has `data-navigate-track`
- `isAsset(el)` — defines which head elements count as “assets”

### Verbatim code quote

From [vendor/livewire/livewire/dist/livewire.js](/home/user/myproject/vendor/livewire/livewire/dist/livewire.js):

```js
function performFetch(uri, callback) {
  let options = {
    headers: {
      "X-Livewire-Navigate": ""
    }
  };
  trigger2("navigate.request", {
    url: uri,
    options
  });
  let finalDestination;
  let status;
  fetch(uri, options).then((response) => {
    let destination = createUrlObjectFromString(uri);
    finalDestination = createUrlObjectFromString(response.url);
    if (destination.pathname + destination.search === finalDestination.pathname + finalDestination.search) {
      finalDestination.hash = destination.hash;
    }
    status = response.status;
    return response.text();
  }).then((html) => {
    callback(html, finalDestination, status);
  });
}
```

```js
function mergeNewHead(newHead) {
  let children = Array.from(document.head.children);
  let headChildrenHtmlLookup = children.map((i) => i.outerHTML);
  let garbageCollector = document.createDocumentFragment();
  let touchedHeadElements = [];
  let remoteScriptsPromises = [];
  for (let child of Array.from(newHead.children)) {
    if (isAsset(child)) {
      if (!headChildrenHtmlLookup.includes(child.outerHTML)) {
        if (isTracked(child)) {
          if (ifTheQueryStringChangedSinceLastRequest(child, children)) {
            setTimeout(() => window.location.reload());
          }
        }
        if (isScript(child)) {
          try {
            remoteScriptsPromises.push(injectScriptTagAndWaitForItToFullyLoad(cloneScriptTag(child)));
          } catch (error2) {
          }
        } else {
          document.head.appendChild(child);
        }
      } else {
        garbageCollector.appendChild(child);
      }
      touchedHeadElements.push(child);
    }
  }
  for (let child of Array.from(document.head.children)) {
    if (!isAsset(child))
      child.remove();
  }
  for (let child of Array.from(newHead.children)) {
    if (child.tagName.toLowerCase() === "noscript")
      continue;
    document.head.appendChild(child);
  }
  return Promise.all(remoteScriptsPromises);
}
```

```js
function isTracked(el) {
  return el.hasAttribute("data-navigate-track");
}

function isAsset(el) {
  return el.tagName.toLowerCase() === "link" && el.getAttribute("rel").toLowerCase() === "stylesheet" || el.tagName.toLowerCase() === "style" || el.tagName.toLowerCase() === "script";
}
```

### Interpretation

- `<link rel="icon">` is **implicitly excluded** from `isAsset(el)` because only `link[rel="stylesheet"]`, `<style>`, and `<script>` match.
- But the original hypothesis was incomplete: `mergeNewHead(newHead)` does **not** stop after removing non-assets from the current head.
- The second loop appends **all** children from `newHead` except `<noscript>`:

```js
for (let child of Array.from(newHead.children)) {
  if (child.tagName.toLowerCase() === "noscript")
    continue;
  document.head.appendChild(child);
}
```

- So `<link rel="icon">` is not treated as a tracked/persisted asset, but it is also **not permanently excluded from the merged head**. If the server returns the favicon tag in the new HTML, this code will append it back into `<head>`.

## 2. Task 2 findings — step-by-step observed behavior with the exact head state before/after

### Limitation

A literal browser/DevTools observation could not be performed in this workspace because no browser binary or browser automation runtime is installed here. I therefore used authenticated, read-only HTTP requests against the running dev app at `http://127.0.0.1:8080` to verify:

- the full-page admin HTML
- the `X-Livewire-Navigate` response payload returned by the live app for the same in-panel transition

This is runtime evidence from the live dev server, but it is **not** a direct Elements-panel screenshot.

### Login used for runtime verification

The repo contains a seeded local admin account in [database/seeders/AdminAccountSeeder.php](/home/user/myproject/database/seeders/AdminAccountSeeder.php#L13):

- `admin@example.com`
- password: `password`

The local login accepted a Turnstile test-style token and redirected successfully to `/admin-dashboard`.

### Step 1 — Full page load of `/admin-dashboard`

Observed via authenticated runtime HTTP fetch of `/admin-dashboard`.

Exact favicon tag present in `<head>`:

```html
<link rel="icon" href="/Images/icon.png" />
```

Observed head fragment:

```html
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
<link rel="icon" href="/Images/icon.png" />
<title>
    Admin Dashboard
     -
    TheraLink
</title>
```

### Step 2 — In-panel navigate target: Contact Submissions

Direct browser click observation was not available here.

Instead, I requested the same target route with the Livewire navigate header:

- URL: `/admin-dashboard/contact-submissions`
- Request header: `X-Livewire-Navigate:`

### Step 3 — Navigate response payload inspection

The live server’s navigate response **does contain** the favicon tag in its returned HTML.

Exact fragment from the `X-Livewire-Navigate` response body for `/admin-dashboard/contact-submissions`:

```html
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />

                    <link rel="icon" href="/Images/icon.png" />


        <title>
            Contact Submissions
             -
            TheraLink
        </title>
```

This means the server is sending the favicon tag to Livewire during SPA navigation.

### Step 4 — What can and cannot be claimed about the post-navigation head

What was directly verified:

- full-page `/admin-dashboard` contains `<link rel="icon" href="/Images/icon.png" />`
- full-page `/admin-dashboard/contact-submissions` contains `<link rel="icon" href="/Images/icon.png" />`
- the live `X-Livewire-Navigate` response for `/admin-dashboard/contact-submissions` also contains `<link rel="icon" href="/Images/icon.png" />`

What was **not** directly observed in this workspace:

- the browser’s actual DOM state in Elements panel immediately after a `wire:navigate` click without reload

However, given the exact `mergeNewHead(newHead)` code above, the original “Livewire removes the favicon because it is not an asset” hypothesis does not match the full implementation. The code removes non-assets from the old head, then appends all children from the new head, and the live navigate response includes the favicon tag.

## 3. Verdict

**CONTRADICT** — the evidence contradicts the original SPA head-merge hypothesis as stated, because Livewire does not treat `rel="icon"` as an asset, but it still appends the new response head children afterward, and the live navigate response from the server includes the favicon tag.

## 4. Any new hypothesis if the evidence contradicts the original one

More plausible alternatives now are:

- the missing favicon is caused by a browser-specific favicon caching/rendering quirk rather than Livewire dropping the tag from the merged head
- some later client-side mutation outside `mergeNewHead()` is altering the head after navigation
- the issue only reproduces in an actual browser session under conditions not visible through HTTP alone, such as duplicate head nodes, favicon cache reuse, or a post-navigation script side effect
- the originally observed “missing favicon” may depend on a specific browser, tab state, or navigation sequence rather than the generic Livewire head merge path

## STOP

STOP. Do not proceed to any fix. Wait for Najdi’s review.
