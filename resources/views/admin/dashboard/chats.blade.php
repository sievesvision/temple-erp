{{-- Support Chats / Previous Chats tabs of /admin/dashboard (moved unchanged from dashboard.blade.php). --}}
<style>
    /* Staff/Admin Chat Support Styles */
    .chat-layout {
        display: flex;
        height: calc(100vh - 200px);
        background: white;
        border-radius: 12px;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.03);
        border: 1px solid rgba(37, 99, 235, 0.08);
        overflow: hidden;
    }
    .chat-sidebar {
        width: 320px;
        border-right: 1px solid #f1f5f9;
        display: flex;
        flex-direction: column;
        background: #f8fafc;
    }
    .chat-sidebar-header {
        padding: 20px;
        border-bottom: 1px solid #f1f5f9;
        font-weight: 700;
        color: #0f172a;
    }
    .chat-sessions-list {
        flex: 1;
        overflow-y: auto;
    }
    .chat-session-item {
        padding: 16px 20px;
        border-bottom: 1px solid #f1f5f9;
        cursor: pointer;
        transition: all 0.2s;
        display: flex;
        flex-direction: column;
        gap: 4px;
    }
    .chat-session-item:hover {
        background: #eff6ff;
    }
    .chat-session-item.active {
        background: #cbd5e1;
        border-left: 4px solid #2563eb;
    }
    .chat-session-devotee {
        font-weight: 600;
        font-size: 14.5px;
        color: #0f172a;
    }
    .chat-session-email {
        font-size: 12px;
        color: #64748b;
    }
    .chat-session-time {
        font-size: 11px;
        color: #2563eb;
        align-self: flex-end;
    }
    .chat-main {
        flex: 1;
        display: flex;
        flex-direction: column;
        background: #f8fafc;
    }
    .chat-main-header {
        padding: 16px 24px;
        background: white;
        border-bottom: 1px solid #f1f5f9;
        display: flex;
        justify-content: space-between;
        align-items: center;
    }
    .chat-main-devotee-info {
        display: flex;
        flex-direction: column;
    }
    .chat-main-devotee-name {
        font-weight: 700;
        font-size: 16px;
        color: #0f172a;
    }
    .chat-main-devotee-email {
        font-size: 12.5px;
        color: #64748b;
    }
    .chat-area-messages {
        flex: 1;
        padding: 24px;
        overflow-y: auto;
        display: flex;
        flex-direction: column;
        gap: 16px;
    }
    .chat-msg-row-staff {
        display: block;
        width: 100%;
        clear: both;
        margin-bottom: 8px;
    }
    .chat-bubble-staff {
        max-width: 75%;
        padding: 12px 18px;
        border-radius: 12px;
        font-size: 14px;
        line-height: 1.45;
        word-wrap: break-word;
        display: inline-block;
        box-shadow: 0 2px 8px rgba(0,0,0,0.02);
    }
    .chat-msg-row-staff.devotee .chat-bubble-staff {
        background: white;
        color: #0f172a;
        border-bottom-left-radius: 4px;
        float: left;
        border-left: 3px solid #2563eb;
    }
    .chat-msg-row-staff.staff .chat-bubble-staff {
        background: linear-gradient(135deg, #2563eb, #3b82f6);
        color: white;
        border-bottom-right-radius: 4px;
        float: right;
    }
    .chat-msg-row-staff.bot .chat-bubble-staff {
        background: #e2e8f0;
        color: #475569;
        border-bottom-left-radius: 4px;
        float: left;
        font-style: italic;
    }
    .chat-bubble-sender {
        font-size: 10px;
        font-weight: 700;
        margin-bottom: 4px;
        text-transform: uppercase;
    }
    .chat-msg-row-staff.devotee .chat-bubble-sender {
        color: #2563eb;
    }
    .chat-msg-row-staff.staff .chat-bubble-sender {
        color: rgba(255,255,255,0.7);
        text-align: right;
    }
    .chat-msg-row-staff.bot .chat-bubble-sender {
        color: #64748b;
    }
    .chat-footer-staff {
        padding: 18px 24px;
        background: white;
        border-top: 1px solid #f1f5f9;
        display: flex;
        gap: 12px;
    }
    .chat-input-staff {
        flex: 1;
        border: 1px solid rgba(37, 99, 235, 0.25);
        border-radius: 12px;
        padding: 10px 20px;
        font-size: 14px;
        outline: none;
    }
    .chat-input-staff:focus {
        border-color: #2563eb;
    }
    .chat-btn-send-staff {
        background: linear-gradient(135deg, #2563eb, #3b82f6);
        color: white;
        border: none;
        padding: 10px 24px;
        border-radius: 12px;
        font-weight: 600;
        font-size: 14.5px;
        box-shadow: 0 4px 10px rgba(37, 99, 235, 0.2);
        transition: all 0.2s;
    }
    .chat-btn-send-staff:hover {
        transform: translateY(-1px);
        box-shadow: 0 6px 14px rgba(37, 99, 235, 0.35);
    }
    .chat-empty-state {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        height: 100%;
        color: #64748b;
        gap: 12px;
    }
    .chat-empty-state i {
        font-size: 48px;
        color: #cbd5e1;
    }
</style>

        @php
          $isPrevChats = request()->get('tab') == 'prev_chats';
        @endphp
        <!-- SUPPORT CHATS SECTION -->
        <div class="chat-layout animate__animated animate__fadeIn">
          <!-- Sidebar / Active Sessions List -->
          <div class="chat-sidebar">
            <div class="chat-sidebar-header d-flex justify-content-between align-items-center">
              @if($isPrevChats)
                <span><i class="bi bi-clock-history text-warning me-2"></i>Completed Chats</span>
                <input type="hidden" id="chatSessionTypeFilter" value="ended">
              @else
                <span><i class="bi bi-chat-dots-fill text-warning me-2"></i>Support Chats</span>
                <select id="chatSessionTypeFilter" class="form-select form-select-sm border-0 bg-transparent text-warning fw-bold p-0" style="width: auto; cursor: pointer; box-shadow: none; font-size: 14px;">
                  <option value="active" selected>Active</option>
                  <option value="ended">History</option>
                </select>
              @endif
            </div>
            <div class="chat-sessions-list" id="staffChatSessionsList">
              <div class="p-4 text-center text-muted">Loading chats...</div>
            </div>
          </div>

          <!-- Main Chat Area -->
          <div class="chat-main" id="staffChatMain">
            <div class="chat-empty-state">
              <i class="bi bi-chat-left-dots"></i>
              <h5>Select a conversation</h5>
              @if($isPrevChats)
                <p class="small text-muted">Choose a completed devotee support session from the list to view the history.</p>
              @else
                <p class="small text-muted">Choose an active devotee support session from the list to start replying.</p>
              @endif
            </div>
          </div>
        </div>
