/**
 * 岚序 - 分片上传 / 断点续传前端
 *
 * 用法：
 *   LanxuUpload.upload(file, {
 *     singleUrl, chunkUrl, statusUrl, finishUrl, abortUrl,
 *     token, postId,
 *     chunkEnabled, chunkSize, maxBytes,
 *     onProgress: function (percent, loaded, total, text) {},
 *     onStatus: function (text) {}
 *   }).then(function (res) { ... });
 *
 * 断点续传：
 *   - 页面不关：网络恢复后自动重试没传完的分片；
 *   - 页面关了：重新选择同一个文件，会根据文件名、大小、修改时间找回 upload_id，只补没传的块。
 */
(function () {
  'use strict';
  if (window.LanxuUpload) return;

  var LS_KEY = 'lanxu_upload_resume_v1';
  var MAX_RETRY = 30;

  function hasStorage() {
    try {
      var k = '__lanxu_test__';
      localStorage.setItem(k, '1');
      localStorage.removeItem(k);
      return true;
    } catch (e) {
      return false;
    }
  }

  function readStore() {
    if (!hasStorage()) return {};
    try {
      var raw = localStorage.getItem(LS_KEY);
      var obj = raw ? JSON.parse(raw) : {};
      return obj && typeof obj === 'object' ? obj : {};
    } catch (e) {
      return {};
    }
  }

  function writeStore(obj) {
    if (!hasStorage()) return;
    try {
      var keys = Object.keys(obj);
      // 只保留最近 30 条，避免 localStorage 越积越多
      if (keys.length > 30) {
        keys.sort(function (a, b) {
          return (obj[b].updated || 0) - (obj[a].updated || 0);
        });
        keys.slice(30).forEach(function (k) { delete obj[k]; });
      }
      localStorage.setItem(LS_KEY, JSON.stringify(obj));
    } catch (e) {}
  }

  function fingerprint(file) {
    return [file.name || 'file', file.size || 0, file.lastModified || 0].join('|');
  }

  function uuid32() {
    var bytes = new Uint8Array(16);
    if (window.crypto && window.crypto.getRandomValues) {
      window.crypto.getRandomValues(bytes);
    } else {
      for (var i = 0; i < 16; i++) bytes[i] = Math.floor(Math.random() * 256);
    }
    var out = '';
    for (var j = 0; j < bytes.length; j++) out += ('0' + bytes[j].toString(16)).slice(-2);
    return out;
  }

  function sleep(ms, state) {
    return new Promise(function (resolve) {
      var timer = setTimeout(done, ms);
      function done() {
        clearTimeout(timer);
        if (state) state.timer = null;
        resolve();
      }
      if (state) {
        state.timer = timer;
        state.wake = done;
      }
    });
  }

  function parseResponse(text, status) {
    var obj;
    try {
      obj = JSON.parse(text);
    } catch (e) {
      obj = { ok: false, msg: '服务器返回异常（HTTP ' + status + '）' };
    }
    if (!obj || typeof obj !== 'object') {
      obj = { ok: false, msg: '服务器返回异常' };
    }
    obj.__status = status || 0;
    return obj;
  }

  function requestJSON(url, fd, token, timeout) {
    var ctrl = null;
    var timer = null;
    var opts = { method: 'POST', body: fd, credentials: 'same-origin' };
    if (token) {
      fd.append('_token', token);
      opts.headers = { 'X-CSRF-TOKEN': token };
    }
    if (window.AbortController) {
      ctrl = new AbortController();
      opts.signal = ctrl.signal;
    }
    return new Promise(function (resolve, reject) {
      if (ctrl) {
        timer = setTimeout(function () {
          try { ctrl.abort(); } catch (e) {}
          reject({ network: true, timeout: true });
        }, timeout || 90000);
      }
      fetch(url, opts).then(function (r) {
        return r.text().then(function (text) {
          if (timer) clearTimeout(timer);
          resolve(parseResponse(text, r.status));
        });
      }).catch(function (err) {
        if (timer) clearTimeout(timer);
        reject({ network: true, error: err });
      });
    });
  }

  function singleUpload(file, opts) {
    return new Promise(function (resolve) {
      var fd = new FormData();
      fd.append('file', file);
      if (opts.postId) fd.append('post_id', opts.postId);
      if (opts.token) fd.append('_token', opts.token);
      var xhr = new XMLHttpRequest();
      xhr.open('POST', opts.singleUrl);
      if (opts.token) xhr.setRequestHeader('X-CSRF-TOKEN', opts.token);
      xhr.upload.onprogress = function (e) {
        if (e.lengthComputable && opts.onProgress) {
          var pct = Math.round(e.loaded / e.total * 100);
          opts.onProgress(pct, e.loaded, e.total, '上传中 ' + pct + '%');
        }
      };
      xhr.onload = function () {
        var res = parseResponse(xhr.responseText || '', xhr.status);
        resolve(res);
      };
      xhr.onerror = function () {
        resolve({ ok: false, msg: '网络错误，请重试' });
      };
      xhr.onabort = function () {
        resolve({ ok: false, msg: '已取消上传' });
      };
      if (opts.onStatus) opts.onStatus('上传中…');
      xhr.send(fd);
      opts._xhr = xhr;
    });
  }

  function makeFd(opts, id, index, total, file, chunkSize, blob) {
    var fd = new FormData();
    fd.append('upload_id', id);
    fd.append('index', String(index));
    fd.append('total', String(total));
    fd.append('size', String(file.size));
    fd.append('chunk_size', String(chunkSize));
    fd.append('name', file.name || 'file');
    if (opts.postId) fd.append('post_id', String(opts.postId));
    fd.append('file', blob, 'chunk.bin');
    return fd;
  }

  function statusText(done, total, bytes, size) {
    var pct = size > 0 ? Math.round(bytes / size * 100) : 0;
    return '已上传 ' + done + '/' + total + ' 片（' + pct + '%）';
  }

  async function findResume(file, opts, state) {
    var fp = fingerprint(file);
    var store = readStore();
    var item = store[fp];
    var chunkSize = opts.chunkSize || 1048576;
    if (opts.maxBytes && file.size > opts.maxBytes) {
      return { error: '文件超过分片上传上限（' + Math.round(opts.maxBytes / 1048576) + ' MB）' };
    }
    if (item && item.id && item.size === file.size && item.name === file.name) {
      var fd = new FormData();
      fd.append('upload_id', item.id);
      if (opts.postId) fd.append('post_id', String(opts.postId));
      try {
        var st = await requestJSON(opts.statusUrl, fd, opts.token, 20000);
        if (st && st.ok && st.size === file.size && st.name === file.name) {
          if (st.chunk_size && st.chunk_size !== chunkSize) {
            // 后台改过分片大小，旧分片无法按新大小拼接，只能重新开始
            delete store[fp];
            writeStore(store);
          } else {
            if (opts.onStatus) opts.onStatus('发现未完成上传，从断点继续…');
            return { id: item.id, uploaded: st.uploaded || [], received: st.received || 0, chunkSize: chunkSize };
          }
        } else {
          delete store[fp];
          writeStore(store);
        }
      } catch (e) {
        // 查询失败不删记录：网络恢复后仍用原 upload_id 继续，服务端会自动跳过已完整的分片
        if (item && item.id) {
          if (opts.onStatus) opts.onStatus('暂时无法查询断点，先按原会话继续…');
          return { id: item.id, uploaded: [], received: 0, chunkSize: chunkSize };
        }
      }
    }
    var id = uuid32();
    store[fp] = { id: id, name: file.name, size: file.size, chunkSize: chunkSize, updated: Date.now() };
    writeStore(store);
    return { id: id, uploaded: [], received: 0, chunkSize: chunkSize };
  }

  async function sendChunkWithRetry(fd, opts, state) {
    var attempt = 0;
    while (!state.aborted) {
      try {
        var res = await requestJSON(opts.chunkUrl, fd, opts.token, 90000);
        // 4xx 是明确的业务错误，重试没意义（429 除外）
        if (res.__status >= 400 && res.__status < 500 && res.__status !== 429) {
          return res;
        }
        if (res.__status >= 500 || res.__status === 429) {
          throw { network: true };
        }
        return res;
      } catch (e) {
        if (state.aborted) return { ok: false, aborted: true, msg: '已取消上传' };
        attempt++;
        if (attempt >= MAX_RETRY) {
          return { ok: false, network: true, msg: '网络中断，断点已保留；重新选择同一个文件可继续上传' };
        }
        var wait = Math.min(10000, 1000 * Math.pow(2, attempt - 1));
        if (opts.onStatus) opts.onStatus('网络中断，正在重试（' + attempt + '/' + MAX_RETRY + '）…');
        await sleep(wait, state);
      }
    }
    return { ok: false, aborted: true, msg: '已取消上传' };
  }

  async function runChunk(file, opts, state) {
    var chunkSize = opts.chunkSize || 1048576;
    var found = await findResume(file, opts, state);
    if (found.error) return { ok: false, msg: found.error };
    var id = found.id;
    var uploaded = {};
    (found.uploaded || []).forEach(function (i) { uploaded[i] = true; });
    var received = found.received || 0;
    var total = Math.ceil(file.size / chunkSize);
    var restarted = 0;

    if (opts.onProgress) opts.onProgress(Math.round(received / file.size * 100), received, file.size, statusText(Object.keys(uploaded).length, total, received, file.size));

    for (var i = 0; i < total; i++) {
      if (state.aborted) return { ok: false, aborted: true, msg: '已取消上传' };
      if (uploaded[i]) continue;
      var start = i * chunkSize;
      var end = Math.min(file.size, start + chunkSize);
      var blob = file.slice(start, end);
      var fd = makeFd(opts, id, i, total, file, chunkSize, blob);
      var res = await sendChunkWithRetry(fd, opts, state);
      if (!res || !res.ok) {
        if (res && res.aborted) return res;
        if (res && res.restart && restarted < 1) {
          restarted++;
          var store = readStore();
          delete store[fingerprint(file)];
          writeStore(store);
          return runChunk(file, opts, state);
        }
        if (res && res.code === 404) {
          var store2 = readStore();
          delete store2[fingerprint(file)];
          writeStore(store2);
        }
        return res || { ok: false, msg: '上传失败' };
      }
      uploaded[i] = true;
      received += (end - start);
      if (received > file.size) received = file.size;
      var pct = Math.round(received / file.size * 100);
      if (opts.onProgress) opts.onProgress(pct, received, file.size, statusText(Object.keys(uploaded).length, total, received, file.size));
      if (opts.onStatus) opts.onStatus(statusText(Object.keys(uploaded).length, total, received, file.size));
      var st = readStore();
      if (st[fingerprint(file)]) {
        st[fingerprint(file)].updated = Date.now();
        writeStore(st);
      }
    }

    if (opts.onStatus) opts.onStatus('分片已传完，正在合并…');
    var fin = new FormData();
    fin.append('upload_id', id);
    if (opts.postId) fin.append('post_id', String(opts.postId));
    var fres = await requestJSON(opts.finishUrl, fin, opts.token, 300000);
    if (fres && fres.ok) {
      var done = readStore();
      delete done[fingerprint(file)];
      writeStore(done);
      if (opts.onProgress) opts.onProgress(100, file.size, file.size, '上传完成');
      return fres;
    }
    // 合并时发现还有缺片：把 missing 标出来，继续补传
    if (fres && fres.missing && fres.missing.length && restarted < 1) {
      restarted++;
      (fres.missing || []).forEach(function (idx) { delete uploaded[idx]; });
      received = 0;
      for (var k in uploaded) if (uploaded[k]) received += Math.min(chunkSize, file.size - k * chunkSize);
      return runChunk(file, opts, state);
    }
    return fres || { ok: false, msg: '合并分片失败，请重试' };
  }

  function upload(file, opts) {
    opts = opts || {};
    var state = { aborted: false, timer: null, wake: null, _xhr: null };
    var enabled = opts.chunkEnabled !== false && opts.chunkEnabled !== 0 && opts.chunkEnabled !== '0';
    var threshold = opts.chunkSize || 1048576;
    var promise;
    if (!file) {
      return Promise.resolve({ ok: false, msg: '没有选择文件' });
    }
    if (opts.onProgress) opts.onProgress(0, 0, file.size, '准备上传…');
    if (!enabled || file.size <= threshold) {
      promise = singleUpload(file, opts);
      state._xhr = opts._xhr;
    } else {
      promise = runChunk(file, opts, state);
    }
    promise.abort = function () {
      state.aborted = true;
      if (state.wake) state.wake();
      if (state._xhr) {
        try { state._xhr.abort(); } catch (e) {}
      }
      var id = null;
      var store = readStore();
      var item = store[fingerprint(file)];
      if (item) id = item.id;
      if (id) {
        var fd = new FormData();
        fd.append('upload_id', id);
        if (opts.postId) fd.append('post_id', String(opts.postId));
        requestJSON(opts.abortUrl, fd, opts.token, 10000).catch(function () {});
        delete store[fingerprint(file)];
        writeStore(store);
      }
      if (opts.onStatus) opts.onStatus('已取消上传');
    };
    return promise;
  }

  window.LanxuUpload = { upload: upload, version: '1.0.0' };
})();
