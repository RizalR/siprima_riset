(function () {
  function initWidget(widget) {
    const toggle = widget.querySelector('.sip-ai-toggle');
    const panel = widget.querySelector('.sip-ai-panel');
    const close = widget.querySelector('.sip-ai-close');
    const form = widget.querySelector('.sip-ai-form');
    const input = form ? form.querySelector('input[name="message"]') : null;
    const sendButton = form ? form.querySelector('button[type="submit"]') : null;
    const messages = widget.querySelector('.sip-ai-messages');
    const suggestions = widget.querySelectorAll('.sip-ai-suggestions button');
    const endpoint = widget.dataset.endpoint || 'ai_chat_faq.php';
    const csrfToken = widget.dataset.csrfToken || '';
    const whatsappHelpLink = {
      label: 'Konfirmasi via WhatsApp',
      url: 'https://api.whatsapp.com/send?phone=6281243425557&text=Sampaikan%20aduan%20anda,%20NAMA:%20%20,%20NIK:%20%20,%20PERMASALAHAN:'
    };

    if (!toggle || !panel || !form || !input || !messages) return;

    function setOpen(open) {
      panel.hidden = !open;
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      if (open) {
        window.setTimeout(function () {
          input.focus();
        }, 50);
      }
    }

    function appendMessage(text, type, links) {
      const item = document.createElement('div');
      item.className = 'sip-ai-message sip-ai-message-' + type;
      item.textContent = text;

      if (Array.isArray(links) && links.length > 0) {
        const linkWrap = document.createElement('div');
        linkWrap.className = 'sip-ai-links';

        links.forEach(function (link) {
          if (!link || typeof link.url !== 'string' || typeof link.label !== 'string') return;
          const isWhatsapp = /^https:\/\/api\.whatsapp\.com\//.test(link.url);
          const isStatusPage = /^(?:status_permohonan|petugas_desa_status_permohonan)\.php$/.test(link.url);
          if (!isWhatsapp && !isStatusPage) return;

          const anchor = document.createElement('a');
          anchor.href = link.url;
          if (isWhatsapp) {
            anchor.target = '_blank';
            anchor.rel = 'noopener noreferrer';
          }
          anchor.textContent = link.label;
          linkWrap.appendChild(anchor);
        });

        if (linkWrap.children.length > 0) {
          item.appendChild(linkWrap);
        }
      }

      messages.appendChild(item);
      messages.scrollTop = messages.scrollHeight;
      return item;
    }

    async function sendMessage(text) {
      const question = String(text || '').trim();
      if (!question) return;

      appendMessage(question, 'user');
      input.value = '';
      input.disabled = true;
      if (sendButton) sendButton.disabled = true;

      const loading = appendMessage('Sedang menyiapkan jawaban...', 'bot');

      try {
        const response = await fetch(endpoint, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-Token': csrfToken
          },
          body: JSON.stringify({ message: question })
        });

        const data = await response.json().catch(function () {
          return {};
        });

        loading.remove();
        if (!response.ok || !data.success) {
          appendMessage(data.answer || 'Maaf, bantuan chat belum bisa digunakan. Coba lagi nanti.', 'error');
          return;
        }

        const answer = data.answer || 'Maaf, saya belum punya jawaban untuk pertanyaan itu.';
        let links = Array.isArray(data.links) ? data.links : [];
        const hasStatusLink = links.some(function (link) {
          return link && /^(?:status_permohonan|petugas_desa_status_permohonan)\.php$/.test(String(link.url || ''));
        });
        if (!hasStatusLink && /status permohonan selesai|menu (?:petugas desa > )?status permohonan/i.test(answer)) {
          links.push({
            label: 'Buka Status Permohonan',
            url: widget.dataset.userRole === 'petugas_desa'
              ? 'petugas_desa_status_permohonan.php'
              : 'status_permohonan.php'
          });
        }
        if (links.length === 0 && /tombol WhatsApp|6281243425557|dokumen belum ada/i.test(answer)) {
          links = [whatsappHelpLink];
        }

        appendMessage(answer, 'bot', links);
        ensureWhatsappButton(messages, whatsappHelpLink);
      } catch (error) {
        loading.remove();
        appendMessage('Koneksi bantuan chat bermasalah. Periksa jaringan lalu coba lagi.', 'error');
      } finally {
        input.disabled = false;
        if (sendButton) sendButton.disabled = false;
        input.focus();
      }
    }

    function ensureWhatsappButton(container, link) {
      const lastBotMessage = Array.from(container.querySelectorAll('.sip-ai-message-bot')).pop();
      if (!lastBotMessage || lastBotMessage.querySelector('.sip-ai-links a')) return;
      if (!/tombol WhatsApp|6281243425557|dokumen belum ada/i.test(lastBotMessage.textContent || '')) return;

      const linkWrap = document.createElement('div');
      linkWrap.className = 'sip-ai-links';

      const anchor = document.createElement('a');
      anchor.href = link.url;
      anchor.target = '_blank';
      anchor.rel = 'noopener noreferrer';
      anchor.textContent = link.label;

      linkWrap.appendChild(anchor);
      lastBotMessage.appendChild(linkWrap);
      container.scrollTop = container.scrollHeight;
    }

    toggle.addEventListener('click', function () {
      setOpen(panel.hidden);
    });

    if (close) {
      close.addEventListener('click', function () {
        setOpen(false);
      });
    }

    form.addEventListener('submit', function (event) {
      event.preventDefault();
      sendMessage(input.value);
    });

    suggestions.forEach(function (button) {
      button.addEventListener('click', function () {
        setOpen(true);
        sendMessage(button.dataset.question || button.textContent);
      });
    });

    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' && !panel.hidden) {
        setOpen(false);
      }
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.sip-ai-widget').forEach(initWidget);
  });
})();
