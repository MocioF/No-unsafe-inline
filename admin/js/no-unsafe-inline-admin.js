/*global
 nunil_object
 */
jQuery(document).ready(function ($) {
  "use strict";

  var a; // Used for endpoints list.
  var ajax_logs_list;
  var getUrlParameter = function getUrlParameter(sParam) {
    var sPageURL = window.location.search.substring(1);
    var sURLVariables = sPageURL.split("&");
    var sParameterName;
    var i;

    for (i = 0; i < sURLVariables.length; i += 1) {
      sParameterName = sURLVariables[i].split("=");
      if (sParameterName[0] === sParam) {
        return (sParameterName[1] === undefined ?
          true : decodeURIComponent(sParameterName[1]));
      }
    }
    return false;
  };
  var mypage;
  var mytab;
  var tb;

  const { __, _n, sprintf } = wp.i18n;

  // Escapes a value of the database put in HTML (the summary tables): a tag name can contain < and ".
  var nunilEscape = function nunilEscape(value) {
    return String(null === value || undefined === value ? "" : value)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#039;");
  };

  // A request of the tools failed (e.g. 403 for a nonce not valid): message and button enabled again.
  var nunilToolError = function nunilToolError(button, message) {
    $("div#nunil_tools_operation_report").append(microtime(true) + message + "<br>");
    $(button).prop("disabled", false);
  };

  $.fn.extend({
    clearText: function () {
      return this.clone() // clone the element
        .children() // select all the children
        .remove() // remove all the children
        .end() // again go back to selected element
        .text();
    }
  });

  /*!
   * jQuery serialtabs
   * https://github.com/kevinmeunier/jquery-serialtabs
   *
   * Copyright 2022 Meunier Kévin
   * https://www.meunierkevin.com
   *
   * Released under the MIT license
   */
  $.fn.serialtabs = function (options) {
    const settings = $.extend({}, $.fn.serialtabs.defaults, options);
    const base = this;

    $.extend(this, {
      init: function () {
        const event = settings.event + ".serialtabs";
        const fxIn = settings.fxIn;
        settings.fxIn = "show";
        //let $lists = $(this);

        this.each(function () {
          const $list = $(this);
          const $trigger = settings.getTrigger($list);
          const $triggerCurrent = $trigger.filter(".is-current");

          // Responsive design management
          if (settings.mode == "auto") {
            let delay = false;
            $(window).on("resize.serialtabs", function () {
              if (delay !== false) {
                clearTimeout(delay);
              }
              delay = setTimeout(function () {
                base.handleResize($list);
              }, 25);
            });

            // Manual trigger on load
            base.handleResize($list);
          } else {
            $list.attr("data-serialtabs-mode", settings.mode);
          }

          // Show the first element, or the current element
          if ($list.attr("data-serialtabs-mode") == "tabs" &&
            $triggerCurrent.length == 0) {
            $trigger.first().addClass("is-current");
          }

          // Hide all elements on page load
          $trigger.not(".is-current").each(function () {
            const $this = $(this);
            const $target = settings.getTarget($this);
            $target.hide();
          });

          // Bind event
          $trigger.on(event, function (event) {
            const $this = $(this);
            base.handleEvent($this, $list);
            if (event.target.tagName == "A") {
              return true;
            }
          });
        });

        // Restore the initial setting
        settings.fxIn = fxIn;
      },

      handleEvent: function ($trigger, $list) {
        const $target = settings.getTarget($trigger);
        const $triggers = settings.getTrigger($list);
        const $prevTrigger = $triggers.filter(".is-current");
        const $prevTarget = settings.getTarget($prevTrigger);

        // Avoid triggering the event for already displayed elements
        if ($list.attr("data-serialtabs-mode") == "tabs" &&
          $trigger.is($prevTrigger)) {
          return;
        }

        // Hide the previous element
        if ($prevTrigger)
          base.display($prevTrigger, $prevTarget, false);

        // Show the new element
        if (!$trigger.is($prevTrigger))
          base.display($trigger, $target, true);
      },

      display: function ($trigger, $target, action) {
        // Management of the current class
        $trigger[action ? "addClass" : "removeClass"]("is-current");

        // Management of the display state
        $target[action ? settings.fxIn : settings.fxOut]();

        // Check the radio button if existing
        if (action) {
          const $radio = $trigger.find("[type=radio]");
          if ($radio.length)
            $radio.prop("checked", true);
        }
      },

      getTrigger: function ($list) {
        let trigger;

        if (typeof settings.trigger == "string") {
          trigger = $list.find(settings.trigger);
        } else if (typeof settings.trigger == "function") {
          trigger = settings.trigger($list);
        }

        return $(trigger);
      },

      getTarget: function ($trigger) {
        let target;

        if (typeof settings.target == "string") {
          target = $trigger.attr(settings.target);
        } else if (typeof settings.target == "function") {
          target = settings.target($trigger);
        }

        return $(target);
      },

      handleResize: function ($list) {
        const isResponsive = base.isResponsive($list);

        // Update the display mode
        $list.attr("data-serialtabs-mode",
          (isResponsive ? "accordion" : "tabs"));

        // Move the content
        base.moveItems($list, isResponsive);
      },

      isResponsive: function ($list) {
        let breakpoint = $list.data("serialtabs-breakpoint") ?
          $list.data("serialtabs-breakpoint") : 50;

        // Breakpoint calculation
        if (breakpoint == 50)
          $list.children().each(function () {
            breakpoint += $(this).outerWidth();
          });

        // Store the breakpoint (essential)
        $list.data("serialtabs-breakpoint", breakpoint);

        return ($list.parent().width() < breakpoint);
      },

      moveItems: function ($list, isResponsive) {
        const $trigger = settings.getTrigger($list);

        $trigger.each(function () {
          const $this = $(this);
          const $target = settings.getTarget($this);

          if (isResponsive) {
            $target.insertAfter($this);
          } else {
            $target.insertAfter($list);
          }
        });
      }
    });

    // Initialisation
    this.init();
    return this;
  };

  $.fn.serialtabs.defaults = {
    mode: "auto", // 'auto', 'accordion', 'tabs'
    event: "click",
    getTrigger: function ($list) {
      return $list.find("[data-serialtabs]");
    },
    getTarget: function ($trigger) {
      return $($trigger.data("serialtabs"));
    },
    fxIn: "slideDown",
    fxOut: "slideUp"
  };
  /** END jQuery serialtabs */

  /**
   * Used to check at least one checkbox in the array is checked.
   *
   * If it is not, the first checkbox in the array is checked.
   */
  $.fn.checkOneAtLeast = function (targets) {
    var checked = false;
    $(targets).each(function () {
      if ($(this).prop("checked")) {
        checked = true;
      }
    });
    if (false === checked) {
      $(targets)[0].prop("checked", true);
      $(targets)[0].trigger("change");
    }
    return this;
  }

  // Used to order strings in base rules
  function uniqueOrdered(string) {
    const categories = string.split(" ");
    const unique = Array.from(new Set(categories));
    const ordered = [];
    var i;
    for (i = 0; i < unique.length; i += 1) {
      if (unique[i] === "'self'") {
        ordered.push("'self'");
        unique.splice(i, 1);
      }
    }
    for (i = 0; i < unique.length; i += 1) {
      if (unique[i] === "http:") {
        ordered.push("http:");
        unique.splice(i, 1);
      }
    }
    for (i = 0; i < unique.length; i += 1) {
      if (unique[i] === "https:") {
        ordered.push("https:");
        unique.splice(i, 1);
      }
    }
    for (i = 0; i < unique.length; i += 1) {
      if (unique[i] === "data:") {
        ordered.push("data:");
        unique.splice(i, 1);
      }
    }
    for (i = 0; i < unique.length; i += 1) {
      if (unique[i] === "mediastream:") {
        ordered.push("mediastream:");
        unique.splice(i, 1);
      }
    }
    for (i = 0; i < unique.length; i += 1) {
      if (unique[i] === "blob:") {
        ordered.push("blob:");
        unique.splice(i, 1);
      }
    }
    for (i = 0; i < unique.length; i += 1) {
      if (unique[i] === "filesystem:") {
        ordered.push("filesystem:");
        unique.splice(i, 1);
      }
    }
    unique.sort();
    for (i = 0; i < unique.length; i += 1) {
      ordered.push(unique[i]);
    }
    return ordered.join(" ");
  }

  // Get microsecond resolutions using High Resolution Time API
  function microtime(getAsFloat) {
    var s;
    var now;
    var multiplier;

    if (performance !== undefined && performance.now) {
      now = (performance.now() + performance.timing.navigationStart) / 1000;
      multiplier = 1e6; // 1,000,000 for microseconds
    } else {
      now = (Date.now ? Date.now() : new Date().getTime()) / 1000;
      multiplier = 1e3; // 1,000
    }

    // Getting microtime as a float is easy
    if (getAsFloat) {
      return now;
    }

    // Dirty trick to only get the integer part
    s = now | 0;

    return (Math.round((now - s) * multiplier) / multiplier) + " " + s;
  }

  var summaryTablesTimer = null;

  function stopSummaryTablesPolling() {
    clearTimeout(summaryTablesTimer);
    summaryTablesTimer = null;
  }

  function updateSummaryTablesWorker(once) {
    if (once === undefined) {
      // A single polling loop at a time.
      stopSummaryTablesPolling();
    }
    $.ajax({
      complete: function () {
        // Schedule the next request when the current one's complete
        if (once === undefined &&
          $("input[type='checkbox'][name='no-unsafe-inline-tools[capture_enabled]']").prop("checked")) {
          // Also cancels a timer set by a request completed in the meantime.
          stopSummaryTablesPolling();
          summaryTablesTimer = setTimeout(updateSummaryTablesWorker, 25000);
        }
      },
      data: {
        action: "nunil_update_summary_tables"
      },
      dataType: "json",
      success: function (res) {
        var nunil_db_summary_data = "";
        var nunil_external_table_summary_data = "";
        var nunil_inline_table_summary_data = "";
        var nunil_eventhandlers_table_summary_data = "";
        $.each(
          res,
          function (index, label) {
            if ("global" === index) {
              $.each(
                label,
                function (index, value) {
                  var wlText;
                  nunil_db_summary_data += "<tr>";
                  nunil_db_summary_data += "<td data-th=\"" + __("Type", "no-unsafe-inline") + "\">" + nunilEscape(value.type) + "</td>";
                  if ("1" === value.whitelist) {
                    wlText = __("WL", "no-unsafe-inline");
                  } else {
                    wlText = __("BL", "no-unsafe-inline");
                  }
                  nunil_db_summary_data += "<td data-th=\"" + __("Whitelist", "no-unsafe-inline") + "\">" + wlText + "</td>";
                  nunil_db_summary_data += "<td data-th=\"" + __("Num.", "no-unsafe-inline") + "\">" + nunilEscape(value.num) + "</td>";
                  nunil_db_summary_data += "<td data-th=\"" + __("Num. Clusters", "no-unsafe-inline") + "\">" + nunilEscape(value.clusters) + "</td>";
                  nunil_db_summary_data += "</tr>";
                }
              );
            }
            if ("inline" === index) {
              $.each(
                label,
                function (index, value) {
                  var wlText;
                  nunil_inline_table_summary_data += "<tr>";
                  nunil_inline_table_summary_data += "<td data-th=\"" + __("Directive", "no-unsafe-inline") + "\">" + nunilEscape(value.directive) + "</td>";
                  nunil_inline_table_summary_data += "<td data-th=\"" + __("Tagname", "no-unsafe-inline") + "\">" + nunilEscape(value.tagname) + "</td>";
                  nunil_inline_table_summary_data += "<td data-th=\"" + __("Cluster", "no-unsafe-inline") + "\">" + nunilEscape(value.clustername) + "</td>";
                  if ("1" === value.whitelist) {
                    wlText = __("WL", "no-unsafe-inline");
                  } else {
                    wlText = __("BL", "no-unsafe-inline");
                  }
                  nunil_inline_table_summary_data += "<td data-th=\"" + __("Whitelist", "no-unsafe-inline") + "\">" + wlText + "</td>";
                  nunil_inline_table_summary_data += "<td data-th=\"" + __("Num.", "no-unsafe-inline") + "\">" + nunilEscape(value.num) + "</td>";
                  nunil_inline_table_summary_data += "</tr>";
                }
              );
            }
            if ("external" === index) {
              $.each(
                label,
                function (index, value) {
                  var wlText;
                  nunil_external_table_summary_data += "<tr>";
                  nunil_external_table_summary_data += "<td data-th=\"" + __("Directive", "no-unsafe-inline") + "\">" + nunilEscape(value.directive) + "</td>";
                  nunil_external_table_summary_data += "<td data-th=\"" + __("Tagname", "no-unsafe-inline") + "\">" + nunilEscape(value.tagname) + "</td>";
                  nunil_external_table_summary_data += "<td data-th=\"" + __("Nonceable", "no-unsafe-inline") + "\">" + nunilEscape(value.nonceable) + "</td>";
                  switch (value.whitelist) {
                    case "1":
                      wlText = __("WL", "no-unsafe-inline");
                      break;
                    case "0":
                      wlText = __("BL", "no-unsafe-inline");
                      break;
                    default:
                      wlText = "--";
                  }
                  nunil_external_table_summary_data += "<td data-th=\"" + __("Whitelist", "no-unsafe-inline") + "\">" + wlText + "</td>";
                  nunil_external_table_summary_data += "<td data-th=\"" + __("Num.", "no-unsafe-inline") + "\">" + nunilEscape(value.num) + "</td>";
                  nunil_external_table_summary_data += "</tr>";
                }
              );
            }
            if ("events" === index) {
              $.each(
                label,
                function (index, value) {
                  var wlText;
                  nunil_eventhandlers_table_summary_data += "<tr>";
                  nunil_eventhandlers_table_summary_data += "<td data-th=\"" + __("Tagname", "no-unsafe-inline") + "\">" + nunilEscape(value.tagname) + "</td>";
                  nunil_eventhandlers_table_summary_data += "<td data-th=\"" + __("Event Attribute", "no-unsafe-inline") + "\">" + nunilEscape(value.event_attribute) + "</td>";
                  nunil_eventhandlers_table_summary_data += "<td data-th=\"" + __("Cluster", "no-unsafe-inline") + "\">" + nunilEscape(value.clustername) + "</td>";
                  if ("1" === value.whitelist) {
                    wlText = __("WL", "no-unsafe-inline");
                  } else {
                    wlText = __("BL", "no-unsafe-inline");
                  }
                  nunil_eventhandlers_table_summary_data += "<td data-th=\"" + __("Whitelist", "no-unsafe-inline") + "\">" + wlText + "</td>";
                  nunil_eventhandlers_table_summary_data += "<td data-th=\"" + __("Num.", "no-unsafe-inline") + "\">" + nunilEscape(value.num) + "</td>";
                  nunil_eventhandlers_table_summary_data += "</tr>";
                }
              );
            }
          }
        );
        $("#nunil_db_summary_body").html(nunil_db_summary_data);
        $("#nunil_external_table_summary_body").html(nunil_external_table_summary_data);
        $("#nunil_inline_table_summary_body").html(nunil_inline_table_summary_data);
        $("#nunil_eventhandlers_table_summary_body").html(nunil_eventhandlers_table_summary_data);
      },
      type: "post",
      url: nunil_object.ajax_url
    });
  }

  /**
   * Since trustworthy depends on user agent, we shouldnt' limit to https only.
   * However almost all browsers consider only https as trustworthy to deploy a report.
   *
   * https://w3c.github.io/reporting/#header
   * https://w3c.github.io/webappsec-secure-contexts/#is-origin-trustworthy
   */
  function isTrustworthyUrl(url_string) {
    if (!url_string || url_string === '') {
      return false;
    }

    const url = new URL(url_string);

    // Check if the protocol is https
    if (url.protocol === "https:") {
      return true;
    }

    // Check if the host matches 127.0.0.0/8 or ::1/128
    const host = url.hostname;
    if (host === 'localhost' || host === '127.0.0.1' || host === '::1') {
      return true;
    }
    return false;
  }

  function isValidHttpToken(_token) {
    if (_token === '') {
      return false;
    }
    const tokenRegex = /^[!#$%&'*+\-.^_`|~A-Za-z0-9]+$/;
    return typeof _token === 'string' && tokenRegex.test(_token);
  }

  // Briefly highlights the background of the elements (replaces the
  // "highlight" effect of jQuery UI).
  function nunilHighlight($elements) {
    $elements.each(function () {
      this.classList.remove("nunil-highlight");
      // Reading offsetWidth forces a reflow, so the animation restarts.
      void this.offsetWidth;
      this.classList.add("nunil-highlight");
    }).one("animationend", function () {
      this.classList.remove("nunil-highlight");
    });
  }

  function isUniqueNewEndpointKey(_newvalue) {
    var isUnique = true;
    $("input[type='hidden'][name^='no-unsafe-inline[endpoints]'][name$='[name]']").each(function () {
      if (_newvalue === $(this).val()) {
        isUnique = false;
        nunilHighlight($(this).prev());
        return false;
      }
    });
    return isUnique;
  }

  // ajax logs
  var logs_per_page = $("#nunil_logs_per_page").val() || 50; // Default value for logs per page.
  ajax_logs_list = {

    /**
     * method display is used for getting first sets of data
     **/
    display: function () {
      $.ajax({
        beforeSend: function () {
          $("#nunil-spinner-blocks").removeClass("hidden");
        },
        complete: function () {
          $("#nunil-spinner-blocks").addClass("hidden");
        },

        data: {
          _ajax_nunil_logs_nonce: $("#_ajax_nunil_logs_nonce").val(),
          action: "nunil_display_logs",
          per_page: logs_per_page
        },
        dataType: "json",
        error: function (response) {
          console.error("Response: ", response);
        },
        screen_id: $("#screen_id").val(),
        success: function (response) {
          var res = $.parseJSON(response.data);
          $("#nunil-log-table").html(res.display);

          $("tbody").on("click", ".toggle-row", function (e) {
            e.preventDefault();
            $(this).closest("tr").toggleClass("is-expanded")
          });

          ajax_logs_list.init();
          // remove the search button
          $("#message-search-input").prop("placeholder", $("#search-submit").val());
          $("#search-submit").remove();
        },
        url: nunil_object.ajax_url,
        type: "get",
      });
    },

    init: function () {

      var timer;
      var delay = 500;

      $(".tablenav-pages a, .manage-column.sortable a, .manage-column.sorted a").on("click", function (e) {
        e.preventDefault();
        var query = this.search.substring(1);

        var data = {
          paged: ajax_logs_list.__query(query, "paged") || "1",
          order: ajax_logs_list.__query(query, "order") || "desc",
          orderby: ajax_logs_list.__query(query, "orderby") || "created_at",
          "nunil-log-date": $("select[name=nunil-log-date]").val() || "",
          "nunil-log-level": $("select[name=nunil-log-level]").val() || "",
          "s": $("input[name=s]").val() || "",
          "nunil_logs_per_page": $("input[name=nunil_logs_per_page]").val() || "50"
        };
        ajax_logs_list.update(data);
      });

      $("input[name=paged]").off("keyup").on("keyup", function (e) {
        if (13 == e.which)
          e.preventDefault();

        var data = {
          paged: parseInt($("input[name=paged]").val()) || "1",
          order: $("input[name=order]").val() || "desc",
          orderby: $("input[name=orderby]").val() || "created_at",
          "nunil-log-date": $("select[name=nunil-log-date]").val() || "",
          "nunil-log-level": $("select[name=nunil-log-level]").val() || "",
          "s": $("input[name=s]").val() || "",
          "nunil_logs_per_page": $("input[name=nunil_logs_per_page]").val() || "50"
        };

        window.clearTimeout(timer);
        timer = window.setTimeout(function () {
          ajax_logs_list.update(data);
        }, delay);
      });

      $("select[name=nunil-log-date]").off("change").on("change", function (e) {
        e.preventDefault();

      var data = {
        paged: parseInt($("input[name=paged]").val()) || "1",
        order: $("input[name=order]").val() || "desc",
        orderby: $("input[name=orderby]").val() || "created_at",
        "nunil-log-date": $(this).val() || "",
        "nunil-log-level": $("select[name=nunil-log-level]").val() || "",
        "s": $("input[name=s]").val() || "",
        "nunil_logs_per_page": $("input[name=nunil_logs_per_page]").val() || "50"
      };
        window.clearTimeout(timer);
        timer = window.setTimeout(function () {
          ajax_logs_list.update(data);
        }, delay);
      });
      $("select[name=nunil-log-level]").off("change").on("change", function (e) {
        e.preventDefault();
        var data = {
          paged: parseInt($("input[name=paged]").val()) || 1,
          order: $("input[name=order]").val() || "desc",
          orderby: $("input[name=orderby]").val() || "created_at",
          "nunil-log-date": $("select[name=nunil-log-date]").val() || "",
          "nunil-log-level": $(this).val() || "",
          "s": $("input[name=s]").val() || "",
          "nunil_logs_per_page": $("input[name=nunil_logs_per_page]").val() || "50"
        };
        window.clearTimeout(timer);
        timer = window.setTimeout(function () {
          ajax_logs_list.update(data);
        }, delay);
      });
      $("input[name=s]").off("change").on("change", function (e) {
        e.preventDefault();
        var data = {
          paged: parseInt($("input[name=paged]").val()) || "1",
          order: $("input[name=order]").val() || "desc",
          orderby: $("input[name=orderby]").val() || "created_at",
          "nunil-log-date": $("select[name=nunil-log-date]").val() || "",
          "nunil-log-level": $("select[name=nunil-log-level]").val() || "",
          "s": $("input[name=s]").val() || "",
          "nunil_logs_per_page": $("input[name=nunil_logs_per_page]").val() || "50"
        };
        window.clearTimeout(timer);
        timer = window.setTimeout(function () {
          ajax_logs_list.update(data);
        }, delay);
      });

      $("#nunil-logs-form").on("submit", function (e) {
        e.preventDefault();
      });
    },

    /** AJAX call
     *
     * Send the call and replace table parts with updated version!
     *
     * @param    object    data The data to pass through AJAX
     */
    update: function (data) {
      $.ajax({
        beforeSend: function () { // Before we send the request, remove the .hidden class from the spinner and default to inline-block.
          $("#nunil-spinner-blocks").removeClass("hidden");
        },
        complete: function () { // Set our complete callback, adding the .hidden class and hiding the spinner.
          $("#nunil-spinner-blocks").addClass("hidden");
        },
        data: $.extend(
          {
            _ajax_nunil_logs_nonce: $("#_ajax_nunil_logs_nonce").val(),
            action: "nunil_fetch_logs",
            per_page: logs_per_page
          },
          data
        ),
        dataType: "json",
        error: function (response) {
          console.error("Response: ", response);
        },
        success: function (response) {
          var res = $.parseJSON(response.data);
          if (res.rows.length)
            $("#the-list").html(res.rows);
          if (res.column_headers.length)
            $("thead tr, tfoot tr").html(res.column_headers);
          if (res.pagination.bottom.length)
            $(".tablenav.top .tablenav-pages").html($(res.pagination.top).html());
          if (res.pagination.top.length)
            $(".tablenav.bottom .tablenav-pages").html($(res.pagination.bottom).html());
          ajax_logs_list.init();
        },
        url: nunil_object.ajax_url,
        type: "get",
      });
    },

    /**
     * Filter the URL Query to extract variables
     *
     * @see http://css-tricks.com/snippets/javascript/get-url-variables/
     *
     * @param    string    query The URL query part containing the variables
     * @param    string    variable Name of the variable we want to get
     *
     * @return   string|boolean The variable value if available, false else.
     */
    __query: function (query, variable) {

      var vars = query.split("&");
      for (var i = 0; i < vars.length; i++) {
        var pair = vars[i].split("=");
        if (pair[0] == variable)
          return pair[1];
      }
      return false;
    },
  }

    // Open inline help from link
  $("#nunil-help-link").on(
    "click",
    function () {
      $("#contextual-help-link").click();
    }
  );

  // Trigger checkboxes check on select-all click.
  $("#cb-select-all-1").on(
    "click",
    function () {
      $(":checkbox[name*='bulk-select[]']")
        .prop("checked", this.checked)
        .change();
    }
  );

  $("#nunil_tools_operation_report_button_clipboard").on(
    "click",
    function (event) {
      event.preventDefault();
      let textValue;
      let myItem;
      myItem = document.getElementById("nunil_tools_operation_report");
      textValue = myItem.innerText || myItem.textContent;
      CopyToClipboard(textValue, true, $(this).data("notification"),
      $("#nunil_tools_operation_report_container"));
    }
  );

  function CopyToClipboard(value, showNotification, notificationText, divToAppend) {
    navigator.clipboard.writeText(value).then(() => {
      if (typeof showNotification === "undefined") {
        showNotification = true;
      }
      if (typeof notificationText === "undefined") {
        notificationText = "Copied to clipboard";
      }
      if (showNotification) {
        new NunilOperationNotify(notificationText, divToAppend );
      }
    }).catch(err => {
      console.error("Failed to copy text: ", err);
    });

    /**
    var temparea = $("<textarea>");
    $("body").append(temparea);
    temparea
      .val(value)
      .trigger("select");
    document
      .execCommand("copy");
    temparea
      .remove();

    if (typeof showNotification === "undefined") {
      showNotification = true;
    }
    if (typeof notificationText === "undefined") {
      notificationText = "Copied to clipboard";
    }
    if (showNotification) {
      new NunilOperationNotify(notificationText);
    }
    */
  }

  function NunilOperationNotify(notificationText,
    divToAppend = $("#nunil_tools_operation_report_container") ) {
    var notificationTag = $("div.copy-notification");
    if (notificationTag.length == 0) {
      notificationTag = $("<div/>", {
        "class": "copy-notification",
        text: notificationText
      });
      divToAppend.append(notificationTag);

      notificationTag.fadeIn("slow", function () {
        setTimeout(function () {
          notificationTag.fadeOut("slow", function () {
            notificationTag.remove();
          });
        }, 1000);
      });
    }
  }
  // Confirmation dialog to clear the operations report (native <dialog>).
  $("#nunil_tools_operation_report_button_clear").on(
    "click",
    function (event) {
      var dialog = document.getElementById("nunil_tools_operation_report_dialog");
      event.preventDefault();
      if (dialog && !dialog.open) {
        dialog.returnValue = "";
        dialog.showModal();
      }
    }
  );
  // The dialog closes with the value of the pressed button: "ok" or
  // "cancel" (an empty string when it is closed with Esc).
  $("#nunil_tools_operation_report_dialog").on(
    "close",
    function () {
      if ("ok" === this.returnValue) {
        $("#nunil_tools_operation_report").text("");
        NunilOperationNotify($("#nunil_tools_operation_report_button_clear").data("notification"),
          $("#nunil_tools_operation_report_container"));
      }
    }
  );

  // START support box.
  $("#nunil_admin_support_box_button_clipboard").on(
    "click",
    function (event) {
      event.preventDefault();
      let textValue;
      let myItem;
      myItem = document.getElementById("nunil_sys_info_box");
      textValue = myItem.innerText || myItem.textContent;
      CopyToClipboard(textValue, true, $(this).data("notification"), $("#nunil_sys_info_box_container"));
    }
  );

  // END support box.
  // START base rules main tab.
  mypage = getUrlParameter("page");
  mytab = getUrlParameter("tab");
  tb = $("table.nunil-ext-sources tbody");
  if ("no-unsafe-inline" === mypage && "base-rule" === mytab) {
    // The text field of the base rules of a directive (only enabled directives have one):
    // "admin" for the sources added only in the admin area (since 1.4.0).
    function baseRuleField(directive, rules) {
      var option = "admin" === rules ? "no-unsafe-inline-base-rule-admin" : "no-unsafe-inline-base-rule";
      return $(document.getElementById(option + "[" + directive + "_base_rule]"));
    }

    // The sources in a base rule field.
    function baseRuleSources($field) {
      return String($field.val()).split(/\s+/).filter(
        function (source) {
          return "" !== source;
        }
      );
    }

    // The directive and the source of a row of the suggestions table.
    // Cells are found by column class: depending on the WordPress version the
    // primary column (directive) is a <td> or a <th>.
    function suggestion($row) {
      return {
        directive: $row.find(".column-nunil-ext-directive").first().clearText().trim(),
        source: $row.find(".column-nunil-ext-source").first().clearText().trim()
      };
    }

    // Populate -src input field on checkbox check.
    tb.find("input[type='checkbox'][name='bulk-select[]']").on("change",
      function () {
        var $chk = $(this);
        var item = suggestion($chk.closest("tr"));
        var $field = baseRuleField(item.directive, $chk.attr("data-nunil-rules"));
        if (0 === $field.length || "" === item.source) {
          return;
        }
        var sources = baseRuleSources($field);
        if ($chk.prop("checked")) {
          sources.push(item.source);
        } else {
          // Remove the whole source, not a part of another one.
          sources = sources.filter(
            function (source) {
              return source !== item.source;
            }
          );
        }
        $field.val(uniqueOrdered(sources.join(" ")));
      }
    );

    // Check the suggested sources already in the base rules.
    tb.find("tr").each(
      function () {
        var $row = $(this);
        var item = suggestion($row);
        var $chk = $row.find("input[type='checkbox'][name='bulk-select[]']");
        var $field = baseRuleField(item.directive, $chk.attr("data-nunil-rules"));
        if (0 < $field.length && -1 !== baseRuleSources($field).indexOf(item.source)) {
          $chk.prop("checked", true);
        }
      }
    );
  }
  // END base rules main tab.

  // START settings main tab.
  a = $("#nunil-endpoints-list li").length;

  // Create tabs in options page.
  $("[id^=nunil-options-tabs-").addClass("serialtabs-nav-content");
  $(".serialtabs-nav > li").addClass("sub-link-1");
  $('.serialtabs-nav').serialtabs();

  // Handle SRI options in settings tab.
  if ("no-unsafe-inline" === mypage && "settings" === mytab) {
    $("input[type='checkbox'][name='no-unsafe-inline[sri_script]']").on("change",
      function () {
        var chk = $(this);
        if (chk.prop("checked")) {
          if ($("input[type='checkbox'][name='no-unsafe-inline[sri_sha256]']").prop("checked") === false &&
            $("input[type='checkbox'][name='no-unsafe-inline[sri_sha384]']").prop("checked") === false &&
            $("input[type='checkbox'][name='no-unsafe-inline[sri_sha512]']").prop("checked") === false
          ) {
            $("input[type='checkbox'][name='no-unsafe-inline[sri_sha256]']").prop("checked", true);
          }
        }
      }
    );
    $("input[type='checkbox'][name='no-unsafe-inline[sri_link]']").on("change",
      function () {
        var chk = $(this);
        if (chk.prop("checked")) {
          if ($("input[type='checkbox'][name='no-unsafe-inline[sri_sha256]']").prop("checked") === false &&
            $("input[type='checkbox'][name='no-unsafe-inline[sri_sha384]']").prop("checked") === false &&
            $("input[type='checkbox'][name='no-unsafe-inline[sri_sha512]']").prop("checked") === false
          ) {
            $("input[type='checkbox'][name='no-unsafe-inline[sri_sha256]']").prop("checked", true);
          }
        }
      }
    );
    // END SRI options in External script tab.

    // Enable and disable endpoints fields on use_reports toggle.
    if (!$("input[type='checkbox'][name='no-unsafe-inline[use_reports]']").prop("checked")) {
      $("input[type='checkbox'][name='no-unsafe-inline[use_report-uri]']").prop("disabled", true);
      $("input[type='checkbox'][name='no-unsafe-inline[use_report-to]']").prop("disabled", true);
      $("input[type='checkbox'][name='no-unsafe-inline[add_Report-To]']").prop("disabled", true);
      $("input[type='checkbox'][name='no-unsafe-inline[add_Reporting-Endpoints]']").prop("disabled", true);
      $("input[type='text'][name='no-unsafe-inline[group_name]']").prop("disabled", true);
      $("input[type='text'][name='no-unsafe-inline[max_age]']").prop("disabled", true);
      $("input[type='button'][name='no-unsafe-inline[add_new_endpoint]']").prop("disabled", true);
      $("input[type='text'][name='no-unsafe-inline[new_endpoint]']").prop("disabled", true);
      $("input[type='text'][name='no-unsafe-inline[new_endpoint_name]']").prop("disabled", true);
      $(".nunil-btn-del-endpoint").prop("disabled", true);
      $(".nunil-hidden-endpoint").prop("disabled", true);
      $(".nunil-endpoint-string").removeClass("txt-active");
      $(".nunil-endpoint-string-unsaved").removeClass("txt-active-unsaved");
      $(".nunil-endpoint-string").addClass("txt-inactive");
      $(".nunil-endpoint-string-unsaved").addClass("txt-inactive");
    }
    $("input[type='checkbox'][name='no-unsafe-inline[use_reports]']").on("change",
      function () {
        var chk = $(this);
        if (chk.prop("checked")) {
          $("input[type='checkbox'][name='no-unsafe-inline[use_report-uri]']").prop("disabled", false);
          $("input[type='checkbox'][name='no-unsafe-inline[use_report-to]']").prop("disabled", false);
          $("input[type='checkbox'][name='no-unsafe-inline[add_Report-To]']").prop("disabled", false);
          $("input[type='checkbox'][name='no-unsafe-inline[add_Reporting-Endpoints]']").prop("disabled", false);
          $("input[type='text'][name='no-unsafe-inline[group_name]']").prop("disabled", false);
          $("input[type='text'][name='no-unsafe-inline[max_age]']").prop("disabled", false);
          $("input[type='button'][name='no-unsafe-inline[add_new_endpoint]']").prop("disabled", false);
          $("input[type='text'][name='no-unsafe-inline[new_endpoint]']").prop("disabled", false);
          $("input[type='text'][name='no-unsafe-inline[new_endpoint_name]']").prop("disabled", false);
          $(".nunil-btn-del-endpoint").prop("disabled", false);
          $(".nunil-hidden-endpoint").prop("disabled", false);
          $(".nunil-endpoint-string").removeClass("txt-inactive");
          $(".nunil-endpoint-string-unsaved").removeClass("txt-inactive");
          $(".nunil-endpoint-string").addClass("txt-active");
          $(".nunil-endpoint-string-unsaved").addClass("txt-active-unsaved");
          $.fn.checkOneAtLeast([
            $("input[type='checkbox'][name='no-unsafe-inline[use_report-to]']"),
            $("input[type='checkbox'][name='no-unsafe-inline[use_report-uri]']")
          ]);
        } else {
          $("input[type='checkbox'][name='no-unsafe-inline[use_report-uri]']").prop("disabled", true);
          $("input[type='checkbox'][name='no-unsafe-inline[use_report-to]']").prop("disabled", true);
          $("input[type='checkbox'][name='no-unsafe-inline[add_Report-To]']").prop("disabled", true);
          $("input[type='checkbox'][name='no-unsafe-inline[add_Reporting-Endpoints]']").prop("disabled", true);
          $("input[type='text'][name='no-unsafe-inline[group_name]']").prop("disabled", true);
          $("input[type='text'][name='no-unsafe-inline[max_age]']").prop("disabled", true);
          $("input[type='button'][name='no-unsafe-inline[add_new_endpoint]']").prop("disabled", true);
          $("input[type='text'][name='no-unsafe-inline[new_endpoint]']").prop("disabled", true);
          $("input[type='text'][name='no-unsafe-inline[new_endpoint_name]']").prop("disabled", true);
          $(".nunil-btn-del-endpoint").prop("disabled", true);
          $(".nunil-hidden-endpoint").prop("disabled", true);
          $(".nunil-endpoint-string").removeClass("txt-active");
          $(".nunil-endpoint-string-unsaved").removeClass("txt-active-unsaved");
          $(".nunil-endpoint-string").addClass("txt-inactive");
        }
      }
    );
    // admin_nonces acts only with protect_admin (since 1.4.0); the value of the disabled field
    // is kept by the sanitization.
    var $protectAdmin = $("input[type='checkbox'][name='no-unsafe-inline[protect_admin]']");
    $protectAdmin.on("change", function () {
      $("input[type='checkbox'][name='no-unsafe-inline[admin_nonces]']").prop("disabled", !$(this).prop("checked"));
    });
    $protectAdmin.trigger("change");
    $("input[type='checkbox'][name='no-unsafe-inline[use_report-to]']").on("change",
      function () {
        var chk = $(this);
        if (chk.prop("checked")) {
          $.fn.checkOneAtLeast([
            $("input[type='checkbox'][name='no-unsafe-inline[add_Reporting-Endpoints]']"),
            $("input[type='checkbox'][name='no-unsafe-inline[add_Report-To]']")
          ]);
        }
      }
    );

    // needed for event delegation.
    // https://stackoverflow.com/questions/203198/event-binding-on-dynamically-created-elements
    $("#nunil-endpoints-list").on("click", ".nunil-btn-del-endpoint", function () {
      var cloned;
      cloned = $(this).closest("li").clone(true);
      cloned.children("button").removeClass("nunil-btn-del-endpoint").addClass("nunil-btn-restore-endpoint");
      cloned.children("button").children("span.dashicons-remove").addClass("dashicons-plus-alt").removeClass("dashicons-remove");
      cloned.children("button span").addClass("dashicons-plus-alt").removeClass("dashicons-remove");
      cloned.children("span.txt-active-unsaved").addClass("txt-inactive-unsaved").removeClass("txt-active-unsaved");
      cloned.children("span.txt-active").addClass("txt-inactive").removeClass("txt-active");
      cloned.children("input[type='hidden']").each(function () {
        var oldname = $(this).attr("name");
        $(this).attr("name", oldname.replace(/\[endpoints\]/, '[endpoints_deleted]'));
        var oldid = $(this).attr("id");
        $(this).attr("id", oldid.replace(/\[endpoints\]/, '[endpoints_deleted]'));
      });
      $(this).closest("li").remove();
      $("#nunil-endpoints-list").append(cloned);
    });
    $("#nunil-endpoints-list").on("click", ".nunil-btn-restore-endpoint", function () {
      var cloned;
      cloned = $(this).closest("li").clone(true);
      cloned.children("button").removeClass("nunil-btn-restore-endpoint").addClass("nunil-btn-del-endpoint");
      cloned.children("button").children("span.dashicons-plus-alt").addClass("dashicons-remove").removeClass("dashicons-plus-alt");
      cloned.children("button span.dashicons-plus-alt").addClass("dashicons-remove").removeClass("dashicons-plus-alt");
      cloned.children("span.txt-inactive-unsaved").addClass("txt-active-unsaved").removeClass("txt-inactive-unsaved");
      cloned.children("span.txt-inactive").addClass("txt-active").removeClass("txt-inactive");
      cloned.children("input[type='hidden']").each(function () {
        var oldname = $(this).attr("name");
        $(this).attr("name", oldname.replace(/\[endpoints_deleted\]/, '[endpoints]'));
        var oldid = $(this).attr("id");
        $(this).attr("id", oldid.replace(/\[endpoints_deleted\]/, '[endpoints]'));
      });
      $(this).closest("li").remove();
      $("#nunil-endpoints-list").append(cloned);
    });

    $("input[type='text'][name='no-unsafe-inline[new_endpoint]']").on("focus",
      function () {
        $(this).removeClass("nunil-error-input");
      }
    );
    $("input[type='text'][name='no-unsafe-inline[new_endpoint_name]']").on("focus",
      function () {
        $(this).removeClass("nunil-error-input");
      }
    );
    $("input[type='button'][name='no-unsafe-inline[add_new_endpoint]']").on("click",
      function () {
        var new_endpoint;
        var new_endpoint_name;
        var endpoint_name_tag;

        if (!isTrustworthyUrl($("input[type='text'][name='no-unsafe-inline[new_endpoint]']").val())) {
          $("input[type='text'][name='no-unsafe-inline[new_endpoint]']").addClass("nunil-error-input");
          return;
        }
        // Se è il primo endpoint, il nome del gruppo è il nome del nuovo endpoint.
        // Disabilito il campo nome endpoint.
        if (a === 0) {
          nunilHighlight($("input[type='text'][name='no-unsafe-inline[group_name]']"));
          nunilHighlight($("input[type='text'][name='no-unsafe-inline[new_endpoint_name]']"));
          $("input[type='text'][name='no-unsafe-inline[new_endpoint_name]']").prop("disabled", true);
          $("input[type='text'][name='no-unsafe-inline[new_endpoint_name]']").val($("input[type='text'][name='no-unsafe-inline[group_name]']").val().trim());
        } else {
          $("input[type='text'][name='no-unsafe-inline[new_endpoint_name]']").prop("disabled", false);
        }
        if (!isValidHttpToken($("input[type='text'][name='no-unsafe-inline[new_endpoint_name]']").val())) {
          $("input[type='text'][name='no-unsafe-inline[new_endpoint_name]']").addClass("nunil-error-input");
          return;
        }
        if (!isUniqueNewEndpointKey($("input[type='text'][name='no-unsafe-inline[new_endpoint_name]']").val())) {
          $("input[type='text'][name='no-unsafe-inline[new_endpoint_name]']").addClass("nunil-error-input");
          return;
        };

        if (isTrustworthyUrl($("input[type='text'][name='no-unsafe-inline[new_endpoint]']").val()) &&
          isValidHttpToken($("input[type='text'][name='no-unsafe-inline[new_endpoint_name]']").val())) {
          if ($("#nunil-endpoints-list li").length == 0) {
            $("#nunil-endpoints-list").append(
              "<li><span class=\"nunil-btn nunil-btn-endpoint-list\"><span class=\"dashicons dashicons-editor-ul\"></span></span>" +
              "<span class=\"nunil-endpoint-string\"><b>" + __('endpoint URL', 'no-unsafe-inline') + "</b></span>" +
              "<span class= \"nunil-endpoint-string\"><b>" + __('endpoint name', 'no-unsafe-inline') + "</b></span></li>"
            );
          };

          new_endpoint = $("input[type='text'][name='no-unsafe-inline[new_endpoint]']").val().trim();
          new_endpoint_name = $("input[type='text'][name='no-unsafe-inline[new_endpoint_name]']").val().trim();

          if (a === 0) {
            endpoint_name_tag = "<span class=\"nunil-endpoint-string-unsaved-disabled txt-active-unsaved txt-newly\">" + $("input[type='text'][name='no-unsafe-inline[group_name]']").val().trim() + "</span>" +
              "<input class=\"nunil-hidden-endpoint\" type=\"hidden\" id=\"no-unsafe-inline[endpoints][" + a + "][name]\"" +
              "name=\"no-unsafe-inline[endpoints][" + a + "][name]\" value=\"" + $("input[type='text'][name='no-unsafe-inline[group_name]']").val().trim() + "\" />";
          } else {
            endpoint_name_tag = "<span class=\"nunil-endpoint-string-unsaved-disabled txt-active-unsaved txt-newly\">" + new_endpoint_name + "</span>" +
              "<input class=\"nunil-hidden-endpoint\" type=\"hidden\" id=\"no-unsafe-inline[endpoints][" + a + "][name]\"" +
              "name=\"no-unsafe-inline[endpoints][" + a + "][name]\" value=\"" + new_endpoint_name + "\" />";
          }

          $("#nunil-endpoints-list").append(
            "<li>" +
            "<button  class=\"nunil-btn nunil-btn-del-endpoint\" id=\"no-unsafe-inline[del-endpoint][" + a + "]\" " +
            "name=\"no-unsafe-inline[del-endpoint][" + a + "]\" value=\"&#x2425;\">" +
            "<span class=\"dashicons dashicons-remove\"> </span></button>" +
            "<span class=\"nunil-endpoint-string-unsaved txt-active-unsaved txt-newly\">" + new_endpoint + "</span>" +
            "<input class=\"nunil-hidden-endpoint\" type=\"hidden\" id=\"no-unsafe-inline[endpoints][" + a + "][url]\"" +
            "name=\"no-unsafe-inline[endpoints][" + a + "][url]\" value=\"" + new_endpoint + "\" />" +
            endpoint_name_tag +
            "</li>");
          $("input[type='text'][name='no-unsafe-inline[new_endpoint]']").val("");
          $("input[type='text'][name='no-unsafe-inline[new_endpoint_name]']").prop("disabled", false);
          $("input[type='text'][name='no-unsafe-inline[new_endpoint_name]']").val("");
          $("input[type='text'][name='no-unsafe-inline[new_endpoint]']").removeClass("nunil-error-input");
          $("input[type='text'][name='no-unsafe-inline[new_endpoint_name]']").removeClass("nunil-error-input");
          a = a + 1;
        }
      }
    );
  }
  // END endpoint section.

  // Start trusted-types management.
  function uniqueOrderedTypes(string) {
    if ( string !== undefined ) {
      const categories = string.split(" ");
      const unique = Array.from(new Set(categories));
      const ordered = [];
      let allowDuplicates = false;
      var i;
      for (i = 0; i < unique.length; i += 1) {
        if (unique[i] === "'none'") {
          ordered.push("'none'");
          unique.splice(i, 1);
        }
      }
      for (i = 0; i < unique.length; i += 1) {
        if (unique[i] === "default") {
          ordered.push("default");
          unique.splice(i, 1);
        }
      }
      //unique.sort();
      for (i = 0; i < unique.length; i += 1) {
        // this goes ad the end
        if ("'allow-duplicates'" !== unique[i] ) {
          ordered.push(unique[i]);
        } else {
          allowDuplicates = true;
        }
      }
      if ( allowDuplicates ) {
        ordered.push("'allow-duplicates'");
      }
      return ordered.join(" ");
    }
  }

  if ("no-unsafe-inline" === mypage && "settings" === mytab) {
    function checkTrustedTypesFields(){
      const previousVal = $("#no-unsafe-inline\\[trusted-types\\]").val();
      if (previousVal !== undefined) {
        const policies = previousVal.split(" ");
        const values = "'none' 'allow-duplicates'".split(" ");
        values.forEach(function(item) {
          if (policies.indexOf(item) !== -1 ){
            $(`input.no-unsafe-inline-trusted-type-builder[value="${item}"]`)
            .prop("checked", true);
          }
        });
      }
    }
    checkTrustedTypesFields();

    function toggleTrustedTypesFields() {
      let use_trusted_types = $("input[type='checkbox'][name='no-unsafe-inline[use_trusted-types]']").prop("checked");
      if (use_trusted_types) {
        $("#no-unsafe-inline\\[trusted-types\\]").prop("disabled", false);
        $("checkbox[id='no-unsafe-inline_trusted-types_none']").prop("disabled", false);
        $("checkbox[id='no-unsafe-inline_trusted-types_allow-duplicates']").prop("disabled", false);
        $('#nunil-trusted-types-container').fadeTo(1000, 1);
      } else {
        $("#no-unsafe-inline\\[trusted-types\\]").prop("disabled", true);
        $("checkbox[id='no-unsafe-inline_trusted-types_none']").prop("disabled", true);
        $("checkbox[id='no-unsafe-inline_trusted-types_allow-duplicates']").prop("disabled", true);
        $('#nunil-trusted-types-container').fadeTo(1000, 0.5);
      }
    }
    // Initial call to set the correct state on page load.
    toggleTrustedTypesFields();
    // Event listener for changes.
    $("input[type='checkbox'][name='no-unsafe-inline[use_trusted-types]']").on("change",
      function () {
        toggleTrustedTypesFields();
      }
    );
  }

  $(".no-unsafe-inline-trusted-type-builder").on("change",
    function () {
      var $chk = $(this);
      var source = $chk.val();
      var elTarget = $("#no-unsafe-inline\\[trusted-types\\]");
      if ($chk.prop("checked")) {
        var newval = elTarget.val().trim() + " " + source;
        elTarget.val( newval );
        elTarget.val(
          uniqueOrderedTypes(
            elTarget
              .val()
          )
        );
      } else {
        elTarget.val(
          elTarget
            .val()
            .replace(source, "")
        );
        elTarget.val(
          uniqueOrderedTypes(
            elTarget
              .val()
          )
        );
      }
    }
  );
  // End trusted-types management.

  // START tools main tab.
  // Tabs of the database summary (replace the jQuery UI tabs). They are
  // all closed when the page loads, and clicking the open tab closes it.
  // The arrow keys, Home and End move the focus between the tabs; Enter
  // and Space open or close the focused tab.
  (function () {
    var $tabs = $("#nunil-db-sum-tabs [role='tab']");

    function toggleTab($tab) {
      var wasSelected = "true" === $tab.attr("aria-selected");
      $tabs.each(function () {
        $(this).attr("aria-selected", "false").removeClass("nav-tab-active");
        $("#" + $(this).attr("aria-controls")).prop("hidden", true);
      });
      if (!wasSelected) {
        $tab.attr("aria-selected", "true").addClass("nav-tab-active");
        $("#" + $tab.attr("aria-controls")).prop("hidden", false);
      }
    }

    function focusTab(index) {
      $tabs.attr("tabindex", "-1");
      $tabs.eq(index).attr("tabindex", "0").trigger("focus");
    }

    $tabs.on("click", function () {
      focusTab($tabs.index(this));
      toggleTab($(this));
    });

    $tabs.on("keydown", function (event) {
      var index = $tabs.index(this);
      var next;
      switch (event.key) {
        case "ArrowRight":
          next = (index + 1) % $tabs.length;
          break;
        case "ArrowLeft":
          next = (index - 1 + $tabs.length) % $tabs.length;
          break;
        case "Home":
          next = 0;
          break;
        case "End":
          next = $tabs.length - 1;
          break;
        default:
          return;
      }
      event.preventDefault();
      focusTab(next);
    });
  })();
  // AJAX for Clustering button.
  $("#nunil_trigger_clustering").on("click",
    function (e) {
      var clustering_nonce = $("#clustering_nonce").val();
      e.preventDefault();
      $("#nunil_trigger_clustering").prop("disabled", true);
      $.ajax({
        beforeSend: function () { // Before we send the request, remove the .hidden class from the spinner and default to inline-block.
          $("#nunil-spinner-blocks").removeClass("hidden");
        },
        complete: function () { // Set our complete callback, adding the .hidden class and hiding the spinner.
          $("#nunil-spinner-blocks").addClass("hidden");
        },
        data: {
          action: "nunil_trigger_clustering",
          nonce: clustering_nonce
        },
        dataType: "json",
        success: function (res) {
          if (res.type === "success") {
            $("div#nunil_tools_operation_report").append(res.report);
            $("#nunil_trigger_clustering").prop("disabled", false);
            updateSummaryTablesWorker("once");
          } else {
            $("div#nunil_tools_operation_report").append(
              microtime(true) + __("Error in clustering scripts.", "no-unsafe-inline") + "<br>"
            );
            $("#nunil_trigger_clustering").prop("disabled", false);
          }
          $("#nunil_tools_operation_report").animate({
            scrollTop: $("#nunil_tools_operation_report").prop("scrollHeight")
          }, 1000);
        },
        error: function () {
          nunilToolError("#nunil_trigger_clustering", __("Error in clustering scripts.", "no-unsafe-inline"));
        },
        type: "post",
        url: nunil_object.ajax_url
      });
    }
  );

  // AJAX for Test Classifier Button.
  $("#nunil_test_classifier").on("click",
    function (e) {
      var clustering_nonce = $("#test_clussifier_nonce").val();
      e.preventDefault();
      $("#nunil_test_classifier").prop("disabled", true);
      $.ajax({
        beforeSend: function () { // Before we send the request, remove the .hidden class from the spinner and default to inline-block.
          $("#nunil-spinner-blocks").removeClass("hidden");
        },
        complete: function () { // Set our complete callback, adding the .hidden class and hiding the spinner.
          $("#nunil-spinner-blocks").addClass("hidden");
        },
        data: {
          action: "nunil_test_classifier",
          nonce: clustering_nonce
        },
        dataType: "json",
        success: function (res) {
          if (res.type === "success") {
            $("div#nunil_tools_operation_report").append(res.report);
            $("#nunil_test_classifier").prop("disabled", false);
          } else {
            $("div#nunil_tools_operation_report").append(
              microtime(true) + __("Error in test classifier scripts.", "no-unsafe-inline") + "<br>"
            );
            $("#nunil_test_classifier").prop("disabled", false);
          }
          $("#nunil_tools_operation_report").animate({
            scrollTop: $("#nunil_tools_operation_report").prop("scrollHeight")
          }, 1000);
        },
        error: function () {
          nunilToolError("#nunil_test_classifier", __("Error in test classifier scripts.", "no-unsafe-inline"));
        },
        type: "post",
        url: nunil_object.ajax_url
      });
    }
  );

  // AJAX for Clean Database Button.
  $("#nunil_clean_database").on("click",
    function (e) {
      var db_clean_nonce = $("#clean_db_nonce").val();
      if (window.confirm(__("Are you sure you want to clean db data?\n(This will not clear your base rules)", "no-unsafe-inline"))) {
        e.preventDefault();
        $("#nunil_clean_database").prop("disabled", true);
        $.ajax({
          beforeSend: function () { // Before we send the request, remove the .hidden class from the spinner and default to inline-block.
            $("#nunil-spinner-blocks").removeClass("hidden");
          },
          complete: function () { // Set our complete callback, adding the .hidden class and hiding the spinner.
            $("#nunil-spinner-blocks").addClass("hidden");
          },
          data: {
            action: "nunil_clean_database",
            nonce: db_clean_nonce
          },
          dataType: "json",
          success: function (res) {
            if (res.type === "success") {
              $("div#nunil_tools_operation_report").append(res.report);
              $("#nunil_clean_database").prop("disabled", false);
              updateSummaryTablesWorker("once");
            } else {
              $("div#nunil_tools_operation_report").append(
                microtime(true) + __("Error in cleaning tables.", "no-unsafe-inline") + "<br>"
              );
              $("#nunil_clean_database").prop("disabled", false);
            }
            $("#nunil_tools_operation_report").animate({
              scrollTop: $("#nunil_tools_operation_report").prop("scrollHeight")
            }, 1000);
          },
          error: function () {
            nunilToolError("#nunil_clean_database", __("Error in cleaning tables.", "no-unsafe-inline"));
          },
          type: "post",
          url: nunil_object.ajax_url
        });
      } else {
        return false;
      }
    }
  );

  // Remembers the notices of the plugin dismissed by the user (button added by WordPress).
  $(document).on("click", ".notice[data-nunil-notice] .notice-dismiss",
    function () {
      var notice = $(this).closest(".notice");
      $.post(nunil_object.ajax_url, {
        action: "nunil_dismiss_notice",
        nonce: notice.attr("data-nunil-nonce"),
        notice: notice.attr("data-nunil-notice"),
        signature: notice.attr("data-nunil-signature")
      });
    }
  );

  // Confirm of the "Use hashes" button when whitelisted external scripts have no hash.
  $("form.nunil-use-hashes-form").on("submit",
    function (e) {
      var missing = parseInt($(this).attr("data-nunil-missing"), 10) || 0;
      if (missing > 0 && !window.confirm(
        sprintf(
          /* translators: %d is a number of scripts. */
          _n(
            "%d whitelisted external script has no hash: with hashes it will be blocked until you use the Rehash action. The list is in the notice. Continue?",
            "%d whitelisted external scripts have no hash: with hashes they will be blocked until you use the Rehash action. The list is in the notice. Continue?",
            missing,
            "no-unsafe-inline"
          ),
          missing
        )
      )) {
        e.preventDefault();
      }
    }
  );

  // AJAX for Check Page Cache Button.
  $("#nunil_check_page_cache").on("click",
    function (e) {
      e.preventDefault();
      $("#nunil_check_page_cache").prop("disabled", true);
      $.ajax({
        beforeSend: function () {
          $("#nunil-spinner-blocks").removeClass("hidden");
        },
        complete: function () {
          $("#nunil-spinner-blocks").addClass("hidden");
          $("#nunil_check_page_cache").prop("disabled", false);
        },
        data: {
          action: "nunil_check_page_cache",
          nonce: $("#check_page_cache_nonce").val()
        },
        dataType: "json",
        success: function (res) {
          if (res.type === "success") {
            $("div#nunil_tools_operation_report").append(
              res.problem ? "<span class=\"nunil-check-problem\">" + res.report + "</span>" : res.report
            );
          } else {
            $("div#nunil_tools_operation_report").append(
              microtime(true) + __("Error in checking the page cache.", "no-unsafe-inline") + "<br>"
            );
          }
          $("#nunil_tools_operation_report").animate({
            scrollTop: $("#nunil_tools_operation_report").prop("scrollHeight")
          }, 1000);
        },
        error: function () {
          $("div#nunil_tools_operation_report").append(
            microtime(true) + __("Error in checking the page cache.", "no-unsafe-inline") + "<br>"
          );
        },
        type: "post",
        url: nunil_object.ajax_url
      });
    }
  );

  // AJAX for Prune Database Button.
  $("#nunil_prune_database").on("click",
    function (e) {
      var db_prune_nonce = $("#prune_db_nonce").val();
      if (window.confirm(__("Are you sure you want to prune db data?\n(This will reduce cluster size and remove orphans entries from occurences table)", "no-unsafe-inline"))) {
        e.preventDefault();
        $("#nunil_prune_database").prop("disabled", true);
        $.ajax({
          beforeSend: function () { // Before we send the request, remove the .hidden class from the spinner and default to inline-block.
            $("#nunil-spinner-blocks").removeClass("hidden");
          },
          complete: function () { // Set our complete callback, adding the .hidden class and hiding the spinner.
            $("#nunil-spinner-blocks").addClass("hidden");
          },
          data: {
            action: "nunil_prune_database",
            nonce: db_prune_nonce
          },
          dataType: "json",
          success: function (res) {
            if (res.type === "success") {
              $("div#nunil_tools_operation_report").append(res.report);
              $("#nunil_prune_database").prop("disabled", false);
              updateSummaryTablesWorker("once");
            } else {
              $("div#nunil_tools_operation_report").append(
                microtime(true) + __("Error in pruning tables.", "no-unsafe-inline") + "<br>"
              );
              $("#nunil_prune_database").prop("disabled", false);
            }
            $("#nunil_tools_operation_report").animate({
              scrollTop: $("#nunil_tools_operation_report").prop("scrollHeight")
            }, 1000);
          },
          error: function () {
            nunilToolError("#nunil_prune_database", __("Error in pruning tables.", "no-unsafe-inline"));
          },
          type: "post",
          url: nunil_object.ajax_url
        });
      } else {
        return false;
      }
    }
  );

  if ("no-unsafe-inline" === mypage &&
    ("tools" === mytab || null === mytab || false === mytab)) {
    $("input#submit").prop("disabled", true);
    if ($("input[type='checkbox'][name='no-unsafe-inline-tools[capture_enabled]']").prop("checked")) {
      updateSummaryTablesWorker();
    }
  }

  $("input[type='checkbox'][name='no-unsafe-inline-tools[capture_enabled]']").on("change",
    function () {
      var chk = $(this);
      $("input#submit").prop("disabled", false);
      if (chk.prop("checked")) {
        updateSummaryTablesWorker();
      } else {
        stopSummaryTablesPolling();
      }
    }
  );

  $("input[type='checkbox'][name='no-unsafe-inline-tools[test_policy]']").on("change",
    function () {
      var chk = $(this);
      $("input#submit").prop("disabled", false);
      if (chk.prop("checked")) {
        $("input[type='checkbox'][name='no-unsafe-inline-tools[enable_protection]']").prop("checked", false);
      }
    }
  );

  $("input[type='checkbox'][name='no-unsafe-inline-tools[enable_protection]']").on("change",
    function () {
      var chk = $(this);
      $("input#submit").prop("disabled", false);
      if (chk.prop("checked")) {
        $("input[type='checkbox'][name='no-unsafe-inline-tools[test_policy]']").prop("checked", false);
      }
    }
  );
 // END tools section.

  // START Log main tab.
  if ("no-unsafe-inline" === mypage && "logs" === mytab) {
    ajax_logs_list.display();
  }

  // Logs table filters
  $("#nunil-log-date-filter").on("change",
    function () {
      var selectedDate = $(this).val();
      // Perform filtering action based on selected date
      $.ajax({
        type: "POST",
        url: nunil_object.ajax_url,
        data: {
          action: "nunil_filter_logs",
          date: selectedDate
        },
        success: function (response) {
          // Update logs table with filtered data
          $("#nunil-logs-table").html(response);
        }
      });
    }
  );
});