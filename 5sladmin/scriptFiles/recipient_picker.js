/**
 * 5sladmin/scriptFiles/recipient_picker.js
 * 全站共用「六大互斥收件對象選擇器」互動控制器
 */
// =====================================================================
// 全站共用：模式 6「資格篩選規則 (9-emailto)」CRUD 彈窗與下拉選單同步
// =====================================================================
let currentEruleAjaxUrl = "../funcFiles/tool_act_func.php";

function getGlobalToken() {
  return typeof getTokenVal === "function"
    ? getTokenVal()
    : $('input[name="token"]').val() || "";
}

function resetEruleForm() {
  $("#fsl_erule_id").val("0");
  $("#fsl_erule_title").val("");
  $("#fsl_erule_type").val("mb_level");
  $("#fsl_erule_operator").val("IN");
  $("#fsl_erule_val").val("");
  $("#fsl_erule_sort").val("10");
  $("#fslEruleFormTitle")
    .text("新增篩選規則")
    .removeClass("text-warning")
    .addClass("text-primary");
}

function reloadEruleListAndDropdowns() {
  $.post(
    currentEruleAjaxUrl,
    {
      rcpt_ajax: "list_erules",
      token: getGlobalToken(),
    },
    function (res) {
      if (!res || !res.ok) return;
      const items = res.items || [];

      // 1. 更新 Modal 內的管理列表
      const $tbody = $("#fslEruleTableBody").empty();
      if (items.length === 0) {
        $tbody.append(
          '<tr><td colspan="4" class="text-center text-muted py-3">目前尚無任何篩選規則，請由上方表單新增。</td></tr>',
        );
      } else {
        items.forEach(function (rl) {
          const $tr = $(`
                        <tr>
                            <td>${rl.erule_sort}</td>
                            <td class="fw-bold"></td>
                            <td><code class="small">${rl.erule_type} ${rl.erule_operator} ${rl.erule_val}</code></td>
                            <td class="text-end">
                                <button type="button" class="btn btn-outline-primary btn-xs py-0 px-2 btn-edit-erule">編輯</button>
                                <button type="button" class="btn btn-outline-danger btn-xs py-0 px-2 btn-del-erule">刪除</button>
                            </td>
                        </tr>
                    `);
          $tr.find("td:eq(1)").text(rl.erule_title || "規則 #" + rl.erule_id);
          $tr.find(".btn-edit-erule").on("click", function () {
            $("#fsl_erule_id").val(rl.erule_id);
            $("#fsl_erule_title").val(rl.erule_title);
            $("#fsl_erule_type").val(rl.erule_type);
            $("#fsl_erule_operator").val(rl.erule_operator);
            $("#fsl_erule_val").val(rl.erule_val);
            $("#fsl_erule_sort").val(rl.erule_sort);
            $("#fslEruleFormTitle")
              .text("編輯規則 #" + rl.erule_id)
              .removeClass("text-primary")
              .addClass("text-warning");
          });
          $tr.find(".btn-del-erule").on("click", function () {
            if (
              !confirm(
                "確定要刪除規則「" + (rl.erule_title || rl.erule_id) + "」嗎？",
              )
            )
              return;
            $.post(
              currentEruleAjaxUrl,
              {
                rcpt_ajax: "delete_erule",
                erule_id: rl.erule_id,
                token: getGlobalToken(),
              },
              function (dRes) {
                if (dRes && dRes.ok) {
                  resetEruleForm();
                  reloadEruleListAndDropdowns();
                }
              },
              "json",
            );
          });
          $tbody.append($tr);
        });
      }

      // 2. 同步刷新頁面上所有模式 6 的 <select> 下拉選單並保留原選取項目
      $(".rcpt-erule-select").each(function () {
        const $sel = $(this);
        const prevVal = String($sel.val() || "");
        $sel
          .empty()
          .append('<option value="">-- 請選擇預設篩選規則 --</option>');
        items.forEach(function (rl) {
          const label =
            rl.erule_title ||
            "規則 #" +
              rl.erule_id +
              "（" +
              rl.erule_type +
              " " +
              rl.erule_operator +
              " " +
              rl.erule_val +
              "）";
          $sel.append($("<option></option>").val(rl.erule_id).text(label));
        });
        if (prevVal !== "") {
          $sel.val(prevVal).trigger("change");
        }
      });
    },
    "json",
  );
}

$(document).on("click", ".rcpt-btn-manage-erules", function () {
  currentEruleAjaxUrl =
    $(this).data("ajax-url") || "../funcFiles/tool_act_func.php";
  resetEruleForm();
  reloadEruleListAndDropdowns();
  const modalEl = document.getElementById("fslEruleManagerModal");
  if (modalEl) {
    bootstrap.Modal.getOrCreateInstance(modalEl).show();
  }
});

$(document).on("click", "#fslBtnResetErule", resetEruleForm);

$(document).on("click", "#fslBtnSaveErule", function () {
  const titleVal = $.trim($("#fsl_erule_title").val());
  const ruleVal = $.trim($("#fsl_erule_val").val());
  if (!titleVal || !ruleVal) {
    alert("請完整填寫「規則顯示名稱」與「條件比對值」！");
    return;
  }

  const payload = $("#fslEruleForm :input").serializeArray();
  payload.push({ name: "rcpt_ajax", value: "save_erule" });
  payload.push({ name: "token", value: getGlobalToken() });

  $.post(
    currentEruleAjaxUrl,
    payload,
    function (res) {
      if (!res || !res.ok) {
        alert(res && res.msg ? res.msg : "儲存失敗");
        return;
      }
      if (window.parent && window.parent.toastr) {
        window.parent.toastr.success(res.msg);
      }
      resetEruleForm();
      reloadEruleListAndDropdowns();
    },
    "json",
  );
});

(function ($) {
  if (!$) return;

  function initRecipientPicker($box) {
    if ($box.data("rcptInited")) return;
    $box.data("rcptInited", true);

    const prefix = $box.data("prefix") || "rcpt_";
    const ajaxUrl = $box.data("ajax-url") || "../funcFiles/tool_act_func.php";

    function getToken() {
      return typeof getTokenVal === "function"
        ? getTokenVal()
        : $('input[name="token"]').val() || "";
    }

    // 即時向後端試算目前條件符合人數
    let countTimer = null;
    function refreshPreviewCount() {
      clearTimeout(countTimer);
      countTimer = setTimeout(function () {
        const payload = $box.find(":input:enabled").serializeArray();
        payload.push({ name: "rcpt_ajax", value: "preview_count" });
        payload.push({ name: "prefix", value: prefix });
        payload.push({ name: "token", value: getToken() });

        $.post(
          ajaxUrl,
          payload,
          function (res) {
            const $badge = $("#" + prefix + "preview_badge");
            if (res && res.ok) {
              $badge.text(
                "已鎖定 " +
                  res.total +
                  " 位對象（有效信箱 " +
                  res.email +
                  " 筆）",
              );
            }
          },
          "json",
        );
      }, 250);
    }

    // 1. 互斥模式切換：僅啟用當前選中的面板，其餘 5 個面板隱藏並停用表單欄位（防止條件合併）
    function syncActivePanel() {
      const activeMode = String(
        $box.find(".rcpt-mode-radio:checked").val() || "",
      );

      $box
        .find(".rcpt-mode-card")
        .removeClass("border-primary bg-primary-subtle");
      $box
        .find(".rcpt-mode-radio:checked")
        .closest(".rcpt-mode-card")
        .addClass("border-primary bg-primary-subtle");

      $box.find(".rcpt-panel").each(function () {
        const $panel = $(this);
        const isMatch = String($panel.data("mode")) === activeMode;
        if (isMatch) {
          $panel
            .removeClass("d-none")
            .find(":input")
            .not(".rcpt-keep-disabled")
            .prop("disabled", false);
        } else {
          $panel.addClass("d-none").find(":input").prop("disabled", true);
        }
      });

      refreshPreviewCount();
    }

    $box.on("change", ".rcpt-mode-radio", syncActivePanel);
    $box.on("change", ".rcpt-watch", refreshPreviewCount);

    // 全選 / 取消輔助按鈕
    $box.on("click", ".rcpt-btn-checkall", function () {
      const targetSel = $(this).data("target");
      const $chks = $box.find(targetSel + ":enabled");
      const allChecked =
        $chks.length > 0 && $chks.filter(":checked").length === $chks.length;
      $chks.prop("checked", !allChecked);
      refreshPreviewCount();
    });

    // 2. 模式 2：會員即時搜尋與標籤複選
    let searchTimer = null;
    const $searchInput = $("#" + prefix + "mb_search_input");
    const $dropdown = $("#" + prefix + "mb_search_results");
    const $tagsBox = $("#" + prefix + "mb_tags_box");

    $searchInput.on("input focus", function () {
      const kw = $.trim($(this).val());
      clearTimeout(searchTimer);
      searchTimer = setTimeout(function () {
        $.post(
          ajaxUrl,
          {
            rcpt_ajax: "search_members",
            keyword: kw,
            token: getToken(),
          },
          function (res) {
            $dropdown.empty();
            if (!res || !res.ok || !res.items || res.items.length === 0) {
              $dropdown
                .append(
                  '<div class="list-group-item text-muted small">查無符合關鍵字的有效會員</div>',
                )
                .removeClass("d-none");
              return;
            }
            res.items.forEach(function (item) {
              const $a = $(
                '<a href="javascript:void(0)" class="list-group-item list-group-item-action py-1 small"></a>',
              ).text(item.label);
              $a.on("click", function () {
                addMemberTag(item.mb_id, item.label);
                $dropdown.addClass("d-none");
                $searchInput.val("");
              });
              $dropdown.append($a);
            });
            $dropdown.removeClass("d-none");
          },
          "json",
        );
      }, 250);
    });

    function addMemberTag(mbId, label) {
      if ($tagsBox.find('input[value="' + mbId + '"]').length > 0) return;
      $tagsBox.find(".rcpt-empty-tip").remove();

      const $tag = $(`
                <span class="badge text-bg-primary d-inline-flex align-items-center gap-2 px-2 py-2">
                    <span></span>
                    <input type="hidden" name="${prefix}member_ids[]" value="${mbId}">
                    <button type="button" class="btn-close btn-close-white" style="font-size:0.65rem;" aria-label="Remove"></button>
                </span>
            `);
      $tag.find("span").text(label);
      $tag.find("button").on("click", function () {
        $tag.remove();
        if ($tagsBox.find("input").length === 0) {
          $tagsBox.append(
            '<span class="text-muted small rcpt-empty-tip">尚未加入任何會員</span>',
          );
        }
        refreshPreviewCount();
      });
      $tagsBox.append($tag);
      refreshPreviewCount();
    }

    $(document).on("click", function (e) {
      if (
        !$(e.target).closest(
          "#" + prefix + "mb_search_input, #" + prefix + "mb_search_results",
        ).length
      ) {
        $dropdown.addClass("d-none");
      }
    });

    // 3. 模式 3：勾選「全體有效會員」時自動互斥個別等級勾選
    $box.on("change", ".rcpt-lvl-all", function () {
      if ($(this).is(":checked")) {
        $box.find(".rcpt-lvl-item").prop("checked", false);
      }
      refreshPreviewCount();
    });
    $box.on("change", ".rcpt-lvl-item", function () {
      if ($(this).is(":checked")) {
        $box.find(".rcpt-lvl-all").prop("checked", false);
      }
      refreshPreviewCount();
    });

    // 4. 模式 5：課程 -> 梯次 -> 該梯次學員動態三層聯動
    const $courseSel = $("#" + prefix + "course_cascade_sel");
    const $sessSel = $("#" + prefix + "sess_cascade_sel");
    const $stuBox = $("#" + prefix + "sess_students_box");

    $courseSel.on("change", function () {
      const cid = $(this).val();
      $sessSel
        .html('<option value="">載入梯次中...</option>')
        .prop("disabled", true)
        .addClass("rcpt-keep-disabled");
      $stuBox.html(
        '<div class="col-12 text-muted small">請先選擇開課梯次...</div>',
      );
      refreshPreviewCount();

      if (!cid) {
        $sessSel.html('<option value="">-- 請先選擇課程 --</option>');
        return;
      }

      $.post(
        ajaxUrl,
        {
          rcpt_ajax: "get_sessions",
          course_id: cid,
          token: getToken(),
        },
        function (res) {
          $sessSel.empty();
          if (!res || !res.ok || !res.items || res.items.length === 0) {
            $sessSel.append('<option value="">此課程尚無開課梯次</option>');
            return;
          }
          $sessSel.append('<option value="">-- 請選擇開課梯次 --</option>');
          res.items.forEach(function (s) {
            $sessSel.append(
              $("<option></option>").val(s.sess_id).text(s.label),
            );
          });
          $sessSel.prop("disabled", false).removeClass("rcpt-keep-disabled");
        },
        "json",
      );
    });

    $sessSel.on("change", function () {
      const sid = $(this).val();
      $stuBox.html(
        '<div class="col-12 text-muted small">載入本梯次有效學員中...</div>',
      );
      refreshPreviewCount();

      if (!sid) {
        $stuBox.html(
          '<div class="col-12 text-muted small">請先選擇開課梯次...</div>',
        );
        return;
      }

      $.post(
        ajaxUrl,
        {
          rcpt_ajax: "get_session_students",
          sess_id: sid,
          token: getToken(),
        },
        function (res) {
          $stuBox.empty();
          if (!res || !res.ok || !res.items || res.items.length === 0) {
            $stuBox.html(
              '<div class="col-12 text-warning small">此梯次目前尚無已付款有效學員</div>',
            );
            refreshPreviewCount();
            return;
          }
          res.items.forEach(function (stu) {
            const chkId = prefix + "sess_stu_" + stu.mb_id;
            const $col = $(`
                        <div class="col-md-4 col-sm-6">
                            <div class="form-check">
                                <input class="form-check-input ${prefix}sess-stu-chk rcpt-watch" type="checkbox"
                                       name="${prefix}sess_member_ids[]" id="${chkId}" value="${stu.mb_id}" checked>
                                <label class="form-check-label small" for="${chkId}">
                                    ${$("<div>").text(stu.name).html()} <span class="text-muted">(#${stu.mb_id})</span>
                                </label>
                            </div>
                        </div>
                    `);
            $stuBox.append($col);
          });
          refreshPreviewCount();
        },
        "json",
      );
    });

    // 初始化預設模式面板
    syncActivePanel();
  }

  $(function () {
    $(".fsl-rcpt-picker").each(function () {
      initRecipientPicker($(this));
    });
  });

  window.fslInitRecipientPicker = initRecipientPicker;
})(window.jQuery);
