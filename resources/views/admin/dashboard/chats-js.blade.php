        @if(request()->get('tab') === 'chats' || request()->get('tab') === 'prev_chats')
        // Admin chat support variables
        let activeSessionId = null;
        let sessionsPollInterval = null;
        let messagesPollInterval = null;

        function loadSessionsList() {
            const type = $('#chatSessionTypeFilter').val() || 'active';
            const url = type === 'ended' ? '{{ route('admin.chats.history') }}' : '{{ route('admin.chats.active') }}';

            $.get(url, function(res) {
                if (res.success) {
                    const list = $('#staffChatSessionsList');
                    const currentActive = activeSessionId;
                    list.empty();
                    if (res.sessions.length === 0) {
                        list.append('<div class="p-4 text-center text-muted small">No ' + type + ' support chats.</div>');
                        return;
                    }
                    res.sessions.forEach(sess => {
                        const activeClass = currentActive == sess.session_id ? 'active' : '';
                        const timeStr = new Date(sess.updated_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
                        
                        // Pulsing green dot for new devotee messages in active lists
                        const greenDot = (type === 'active' && sess.last_sender_type === 'devotee')
                            ? '<span class="badge bg-success ms-2 animate__animated animate__pulse animate__infinite" style="font-size: 9px; padding: 2px 5px;">New Msg</span>'
                            : '';

                        const item = `
                            <div class="chat-session-item ${activeClass}" data-id="${sess.session_id}" data-name="${sess.devotee_name}" data-email="${sess.devotee_email}" data-status="${sess.status}">
                                <div class="d-flex justify-content-between align-items-center">
                                    <span class="chat-session-devotee">${sess.devotee_name} ${greenDot}</span>
                                    <span class="chat-session-time">${timeStr}</span>
                                </div>
                                <span class="chat-session-email">${sess.devotee_email}</span>
                            </div>
                        `;
                        list.append(item);
                    });
                }
            });
        }

        function loadChatMessages() {
            if (!activeSessionId) return;
            $.get(`${BASE_URL}/admin/chats/${activeSessionId}/messages`, function(res) {
                if (res.success) {
                    const container = $('#staffChatMessagesArea');
                    if (container.length === 0) return;
                    const scrollBottom = container.scrollTop() + container.innerHeight() >= container[0].scrollHeight - 50;
                    
                    container.empty();
                    res.messages.forEach(msg => {
                        const type = msg.sender_type;
                        const sender = type === 'devotee' ? 'Devotee' : (type === 'staff' ? 'You' : 'Mandir Bot');
                        let content = msg.message_text;

                        // Format text formatting
                        content = content
                            .replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>')
                            .replace(/\*(.*?)\*/g, '<em>$1</em>')
                            .replace(/\n/g, '<br>');

                        let bubble = `
                            <div class="chat-msg-row-staff ${type}">
                                <div class="chat-bubble-sender">${sender}</div>
                                <div class="chat-bubble-staff">${content}</div>
                            </div>
                        `;
                        container.append(bubble);
                    });

                    // If session is ended, disable typing inputs and show info alert
                    if (res.session_status === 'ended') {
                        $('#staffChatInput').prop('disabled', true).attr('placeholder', 'This chat has been ended.');
                        $('#staffChatSendBtn').prop('disabled', true);
                        $('#staffEndChatBtn').hide();
                        if ($('#staffChatEndedAlert').length === 0) {
                            container.append('<div id="staffChatEndedAlert" class="alert alert-warning text-center mx-3 my-2 small py-2"><i class="bi bi-info-circle me-1"></i> Devotee has ended this conversation.</div>');
                        }
                    } else {
                        $('#staffChatInput').prop('disabled', false).attr('placeholder', 'Type a reply...');
                        $('#staffChatSendBtn').prop('disabled', false);
                        $('#staffEndChatBtn').show();
                        $('#staffChatEndedAlert').remove();
                    }

                    if (scrollBottom) {
                        container.scrollTop(container[0].scrollHeight);
                    }
                }
            });
        }

        // Reload list when toggling active/ended filter
        $(document).on('change', '#chatSessionTypeFilter', function() {
            loadSessionsList();
        });

        // Handle session click
        $(document).on('click', '.chat-session-item', function() {
            activeSessionId = $(this).data('id');
            const name = $(this).data('name');
            const email = $(this).data('email');
            const status = $(this).data('status');

            $('.chat-session-item').removeClass('active');
            $(this).addClass('active');

            // Render main chat area
            const main = $('#staffChatMain');
            const endBtnHtml = status === 'active' 
                ? `<button class="btn btn-outline-danger btn-sm rounded-pill px-3" id="staffEndChatBtn">End Conversation</button>` 
                : '';

            const footerHtml = status === 'active'
                ? `
                    <div class="chat-footer-staff">
                        <input type="text" class="chat-input-staff" id="staffChatInput" placeholder="Type a reply..." autocomplete="off">
                        <button class="chat-btn-send-staff" id="staffChatSendBtn">Send Reply</button>
                    </div>
                `
                : `
                    <div class="chat-footer-staff justify-content-center bg-light border-top py-3 px-4">
                        <div class="alert alert-secondary text-center w-100 mb-0 py-2 small" style="border-radius: 12px; color: #334155; background-color: #fcf8e3; border: 1px solid #faebcc;">
                            <i class="bi bi-lock-fill me-1"></i> This conversation has been completed and is now read-only.
                        </div>
                    </div>
                `;

            main.empty().html(`
                <div class="chat-main-header">
                    <div class="chat-main-devotee-info">
                        <span class="chat-main-devotee-name">${name}</span>
                        <span class="chat-main-devotee-email">${email}</span>
                    </div>
                    ${endBtnHtml}
                </div>
                <div class="chat-area-messages" id="staffChatMessagesArea">
                    <div class="text-center text-muted small p-4">Loading messages...</div>
                </div>
                ${footerHtml}
            `);

            loadChatMessages();
            setTimeout(() => {
                const area = $('#staffChatMessagesArea');
                if (area.length > 0) area.scrollTop(area[0].scrollHeight);
            }, 300);
        });

        // Handle staff reply send
        $(document).on('click', '#staffChatSendBtn', function() {
            sendStaffReply();
        });

        $(document).on('keypress', '#staffChatInput', function(e) {
            if (e.which === 13) {
                sendStaffReply();
            }
        });

        function sendStaffReply() {
            const input = $('#staffChatInput');
            const text = input.val().trim();
            if (!text || !activeSessionId) return;

            input.val('');

            $.post(`${BASE_URL}/admin/chats/${activeSessionId}/reply`, {
                _token: '{{ csrf_token() }}',
                message: text
            }, function(res) {
                loadChatMessages();
                setTimeout(() => {
                    const area = $('#staffChatMessagesArea');
                    if (area.length > 0) area.scrollTop(area[0].scrollHeight);
                }, 100);
            });
        }

        // Handle staff end chat
        $(document).on('click', '#staffEndChatBtn', function() {
            if (confirm("Are you sure you want to resolve and end this devotee conversation?")) {
                $.post(`${BASE_URL}/admin/chats/${activeSessionId}/end`, {
                    _token: '{{ csrf_token() }}'
                }, function(res) {
                    activeSessionId = null;
                    $('#staffChatMain').html(`
                        <div class="chat-empty-state">
                            <i class="bi bi-chat-left-dots"></i>
                            <h5>Select a conversation</h5>
                            <p class="small text-muted">Choose an active devotee support session from the list to start replying.</p>
                        </div>
                    `);
                    loadSessionsList();
                });
            }
        });

        // Polling Setup
        loadSessionsList();
        sessionsPollInterval = setInterval(loadSessionsList, 5000);
        messagesPollInterval = setInterval(loadChatMessages, 3000);
        @endif
